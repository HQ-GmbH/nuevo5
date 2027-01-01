<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Nuevo5\AdminApi\Controller;

use DateTimeImmutable;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Datev\AccountSlots;
use Nuevo5\Components\Datev\ChartOfAccounts;
use Nuevo5\Components\Datev\DatevException;
use Nuevo5\Components\Datev\DatevLock;
use Nuevo5\Components\Datev\DatevRuns;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\DatevStatus;
use Nuevo5\Components\Datev\ExportConfirmations;
use Nuevo5\Components\Datev\ExportDetails;
use Nuevo5\Components\Datev\ExportProtocol;
use Nuevo5\Components\Datev\OssTaxRules;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * DATEV export (docs/ROADMAP.md, "DATEV-Export"; docs/handbuch/datev-export.md): settings with the defaults of
 * SKR 03 and SKR 04, OSS threshold, background runs (preview, trial export, final export) and the protocol of the
 * final exports with their evidence, the confirmation of the import and lifting the lock.
 *
 * Privileges of the resource "datev" (migration 3190): read (status, settings, runs, OSS), settings (change them),
 * preview (preview runs), export (trial exports, downloads, handover protocol, confirmation of the import, deleting runs), finalize (final exports), unlock (lifting
 * the lock of a final export). Runs are worked on in steps (POST …/runs/{id}/step), like the mass editing of articles
 * (C3c12); the console command nuevo5:datev:export runs them without the browser.
 */
final class DatevController
{
    private const ID = ['id' => '\d+'];

    private const FILE = ['id' => '\d+', 'file' => 'positions|debtors|(?:extf|pdfs|xmls)(?:_[1-9][0-9]{0,3})?'];

    private const KIND_PRIVILEGE = [
        DatevRuns::KIND_PREVIEW => 'preview',
        DatevRuns::KIND_TRIAL => 'export',
        DatevRuns::KIND_FINAL => 'finalize',
    ];

    public function __construct(
        private readonly DatevSettingsStore $store,
        private readonly DatevRuns $runs,
        private readonly DatevStatus $status,
        private readonly DatevLock $lock,
        private readonly OssTaxRules $ossRules,
        private readonly ContentRefresh $contentRefresh,
        private readonly ExportDetails $details,
        private readonly ExportProtocol $protocol,
        private readonly ExportConfirmations $confirmations,
    ) {
    }

    /**
     * Settings with the defaults of both charts, so that the settings page can fill in and compare accounts.
     */
    #[AdminRoute(path: '/datev/settings', methods: ['GET'], name: 'datev.settings', acl: 'datev:read')]
    public function settings(): Response
    {
        return ResponseFactory::json($this->settingsPayload($this->store->load()));
    }

    /**
     * Saves the settings. Missing fields keep their values. With "applyChartDefaults": true the empty accounts are
     * filled with the defaults of the chart; with "replaceAccounts": true all accounts are replaced by them.
     */
    #[AdminRoute(path: '/datev/settings', methods: ['PUT'], name: 'datev.settings.update', acl: 'datev:settings')]
    public function updateSettings(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $apply = $body['applyChartDefaults'] ?? false;
        $replace = $body['replaceAccounts'] ?? false;
        unset($body['applyChartDefaults'], $body['replaceAccounts']);
        if (!\is_bool($apply) || !\is_bool($replace)) {
            throw ProblemException::invalidFields([['field' => !\is_bool($apply) ? 'applyChartDefaults' : 'replaceAccounts', 'code' => 'type']]);
        }
        [$settings, $errors] = DatevSettings::validate($body, $this->store->load());
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if (($apply || $replace) && $settings->chart !== '') {
            $settings = $settings->withChart($settings->chart, $replace);
        }
        $this->store->save($settings, self::userName($context));

        return ResponseFactory::json($this->settingsPayload($settings));
    }

    /**
     * Overview: missing settings and accounts, OSS threshold, open runs, last final export. Also for the hint on the
     * start page.
     */
    #[AdminRoute(path: '/datev/status', methods: ['GET'], name: 'datev.status', acl: 'datev:read')]
    public function status(): Response
    {
        return ResponseFactory::json($this->status->status());
    }

    /**
     * Threshold for distance sales (section 3c (4) UStG): totals of the previous and the current year from the
     * documents, status and countries.
     */
    #[AdminRoute(path: '/datev/oss', methods: ['GET'], name: 'datev.oss', acl: 'datev:read')]
    public function oss(): Response
    {
        return ResponseFactory::json($this->status->oss());
    }

    /**
     * Tax rules of the shop per EU country compared with the shipped VAT rates (suggestions for OSS).
     */
    #[AdminRoute(path: '/datev/oss/rules', methods: ['GET'], name: 'datev.oss.rules', acl: 'datev:read')]
    public function ossRules(): Response
    {
        return ResponseFactory::json($this->ossRules->overview($this->status->sellerCountry()));
    }

    /**
     * Takes over a shipped rate: {"country": "AT", "taxGroupId": 1, "rate": 20} for one country and tax group, or
     * {"allStandard": true} for the standard rate of all countries. Own rules of the operator are never changed.
     */
    #[AdminRoute(path: '/datev/oss/rules/apply', methods: ['POST'], name: 'datev.oss.rules.apply', acl: 'datev:settings')]
    public function applyOssRule(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $seller = $this->status->sellerCountry();
        if (($body['allStandard'] ?? false) === true) {
            $result = $this->ossRules->applyStandard($seller, self::userName($context));
        } else {
            $errors = [];
            if (!\is_string($body['country'] ?? null) || preg_match('/^[A-Za-z]{2}$/', $body['country']) !== 1) {
                $errors[] = ['field' => 'country', 'code' => 'format'];
            }
            if (!\is_int($body['taxGroupId'] ?? null)) {
                $errors[] = ['field' => 'taxGroupId', 'code' => 'type'];
            }
            if (!\is_int($body['rate'] ?? null) && !\is_float($body['rate'] ?? null)) {
                $errors[] = ['field' => 'rate', 'code' => 'type'];
            }
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            try {
                $result = $this->ossRules->apply($seller, (string) $body['country'], (int) $body['taxGroupId'], (float) $body['rate'], self::userName($context));
            } catch (DatevException $exception) {
                throw ProblemException::invalidFields([['field' => $exception->reason === 'tax_group' ? 'taxGroupId' : $exception->reason, 'code' => 'choice']]);
            }
        }

        // Active rules decide on the gross prices of every page
        $this->contentRefresh->everything();

        return ResponseFactory::json(['result' => $result] + $this->ossRules->overview($seller));
    }

    /**
     * "OSS anwenden": {"applied": true} switches the suggested rules on (missing ones of the standard tax group are
     * created first), false switches them off. Own rules stay as they are.
     */
    #[AdminRoute(path: '/datev/oss/rules/applied', methods: ['PUT'], name: 'datev.oss.rules.applied', acl: 'datev:settings')]
    public function setOssApplied(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        if (!\is_bool($body['applied'] ?? null)) {
            throw ProblemException::invalidFields([['field' => 'applied', 'code' => 'type']]);
        }
        $seller = $this->status->sellerCountry();
        $count = $this->ossRules->setApplied($seller, $body['applied'], self::userName($context));
        $this->contentRefresh->everything();

        return ResponseFactory::json(['switched' => $count] + $this->ossRules->overview($seller));
    }

    #[AdminRoute(path: '/datev/exports', methods: ['GET'], name: 'datev.exports', acl: 'datev:read', query: ['limit'])]
    public function exports(Request $request): Response
    {
        return ResponseFactory::json(['data' => $this->status->exports(self::intQuery($request, 'limit', 50, 1, 500))]);
    }

    /**
     * Protocol of the DATEV export, newest first: changed settings, final, failed and cancelled exports, downloads,
     * reversals and confirmations.
     */
    #[AdminRoute(path: '/datev/log', methods: ['GET'], name: 'datev.log', acl: 'datev:read', query: ['limit', 'page'])]
    public function log(Request $request): Response
    {
        $page = self::intQuery($request, 'page', 1, 1, 100000);
        $limit = self::intQuery($request, 'limit', 20, 1, 200);

        return ResponseFactory::json($this->store->entries($page, $limit) + ['page' => $page, 'limit' => $limit]);
    }

    /**
     * A final export with its evidence and what happened since; for exports made before the evidence "missing" names
     * what is not known.
     */
    #[AdminRoute(path: '/datev/exports/{id}', methods: ['GET'], name: 'datev.exports.detail', acl: 'datev:read', requirements: self::ID)]
    public function export(Request $request): Response
    {
        return ResponseFactory::json($this->ofExport(fn (int $id): array => $this->details->of($id), $request));
    }

    /**
     * Compares a final export with the files on the server and the documents in the shop.
     */
    #[AdminRoute(path: '/datev/exports/{id}/check', methods: ['GET'], name: 'datev.exports.check', acl: 'datev:read', requirements: self::ID)]
    public function check(Request $request): Response
    {
        return ResponseFactory::json($this->ofExport(fn (int $id): array => $this->details->check($id), $request));
    }

    /**
     * Handover protocol of a final export: ?format=pdf&lang=de|en, or ?format=csv with all documents (always German).
     * Noted in the log of the export like its files.
     */
    #[AdminRoute(path: '/datev/exports/{id}/protocol', methods: ['GET'], name: 'datev.exports.protocol', acl: 'datev:export', requirements: self::ID, query: ['format', 'lang'])]
    public function protocol(Request $request, AdminApiContext $context): Response
    {
        $format = $request->query->get('format', 'pdf');
        $language = $request->query->get('lang', 'de');
        $errors = [];
        if (!\in_array($format, ['pdf', 'csv'], true)) {
            $errors[] = ['field' => 'format', 'code' => 'choice'];
        }
        if (!\is_string($language) || !\in_array($language, ExportProtocol::LANGUAGES, true)) {
            $errors[] = ['field' => 'lang', 'code' => 'choice'];
        }
        if ($errors !== [] || !\is_string($language)) {
            throw ProblemException::invalidFields($errors);
        }
        if ($format === 'csv') {
            $file = $this->ofExport(fn (int $id): array => $this->protocol->csv($id), $request);
            $hash = (string) hash_file('sha256', $file['path']);
            $response = new BinaryFileResponse($file['path'], 200, ['Content-Type' => 'text/csv; charset=UTF-8'], false);
            $response->deleteFileAfterSend(true);
        } else {
            $file = $this->ofExport(fn (int $id): array => $this->protocol->pdf($id, $language), $request);
            $hash = hash('sha256', $file['content']);
            $response = new Response($file['content'], 200, ['Content-Type' => 'application/pdf']);
        }
        if (self::startsDownload($request)) {
            $this->details->noteDownload((int) $request->attributes->get('id'), $file['name'], $hash, self::userName($context));
        }
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file['name']));

        return ResponseFactory::secure($response);
    }

    /**
     * Enters what the accounting software reported after the import: {"confirmedOn": "YYYY-MM-DD", "confirmedBy": "…",
     * "countKind": "documents"|"bookings", "count": 79, "sumKind": "balance"|"debit"|"credit", "sumCents": 1336450,
     * "note": "…"}. Number or sum is required. Entries cannot be changed; a correction is a new entry.
     */
    #[AdminRoute(path: '/datev/exports/{id}/confirmations', methods: ['POST'], name: 'datev.exports.confirm', acl: 'datev:export', requirements: self::ID)]
    public function confirm(Request $request, AdminApiContext $context): Response
    {
        $export = $this->ofExport(fn (int $id): array => $this->details->of($id), $request)['export'];
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['confirmedOn', 'confirmedBy', 'countKind', 'count', 'sumKind', 'sumCents', 'note'], true)) {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }
        $on = self::date($body['confirmedOn'] ?? null);
        if ($on === null) {
            $errors[] = ['field' => 'confirmedOn', 'code' => 'format'];
        } elseif ($on > new DateTimeImmutable('today') || $on->format('Y-m-d') < substr((string) $export['createdAt'], 0, 10)) {
            $errors[] = ['field' => 'confirmedOn', 'code' => 'range'];
        }
        $by = \is_string($body['confirmedBy'] ?? null) ? trim($body['confirmedBy']) : '';
        if ($by === '') {
            $errors[] = ['field' => 'confirmedBy', 'code' => 'required'];
        }
        $count = $body['count'] ?? null;
        $sum = $body['sumCents'] ?? null;
        if ($count !== null && (!\is_int($count) || $count < 0 || $count > 2147483647)) {
            $errors[] = ['field' => 'count', 'code' => 'range'];
        }
        if ($sum !== null && (!\is_int($sum) || abs($sum) > 100_000_000_000_00)) {
            $errors[] = ['field' => 'sumCents', 'code' => 'range'];
        }
        if ($count === null && $sum === null) {
            $errors[] = ['field' => 'count', 'code' => 'required'];
        }
        $countKind = $body['countKind'] ?? ExportConfirmations::COUNT_KINDS[0];
        $sumKind = $body['sumKind'] ?? ExportConfirmations::SUM_KINDS[0];
        if (!\in_array($countKind, ExportConfirmations::COUNT_KINDS, true)) {
            $errors[] = ['field' => 'countKind', 'code' => 'choice'];
        }
        if (!\in_array($sumKind, ExportConfirmations::SUM_KINDS, true)) {
            $errors[] = ['field' => 'sumKind', 'code' => 'choice'];
        }
        $note = $body['note'] ?? '';
        if (!\is_string($note)) {
            $errors[] = ['field' => 'note', 'code' => 'type'];
        }
        if ($errors !== [] || $on === null || !\is_string($note)) {
            throw ProblemException::invalidFields($errors);
        }
        $this->confirmations->add((int) $export['id'], $on, $by, (string) $countKind, \is_int($count) ? $count : null, (string) $sumKind, \is_int($sum) ? $sum : null, trim($note), self::userName($context));

        return ResponseFactory::json($this->details->of((int) $export['id']), Response::HTTP_CREATED);
    }

    /**
     * Lifts the lock of a final export (reason required, logged). Its documents are then exported again; they still
     * cannot be changed or deleted.
     */
    #[AdminRoute(path: '/datev/exports/{id}/unlock', methods: ['POST'], name: 'datev.exports.unlock', acl: 'datev:unlock', requirements: self::ID)]
    public function unlock(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $reason = trim(\is_string($body['reason'] ?? null) ? $body['reason'] : '');
        if ($reason === '') {
            throw ProblemException::invalidFields([['field' => 'reason', 'code' => 'required']]);
        }
        try {
            $count = $this->lock->unlock((int) $request->attributes->get('id'), self::userName($context), $reason, $this->store);
        } catch (RuntimeException $exception) {
            throw self::conflict($exception->getMessage(), 'unlock');
        }

        return ResponseFactory::json(['documents' => $count]);
    }

    #[AdminRoute(path: '/datev/runs', methods: ['GET'], name: 'datev.runs', acl: 'datev:read', query: ['limit'])]
    public function listRuns(Request $request): Response
    {
        return ResponseFactory::json(['data' => $this->runs->list(self::intQuery($request, 'limit', 20, 1, 200))]);
    }

    /**
     * Creates a run: {"kind": "preview"|"trial"|"final", "from": "YYYY-MM-DD", "to": "YYYY-MM-DD", "pdfs": bool,
     * "debtors": bool, "background": bool}. With "background" (default true) the common background worker continues
     * the run (cron job "Nuevo5BackgroundRuns", console "nuevo5:runs:work"); GET …/runs/{id} shows the progress.
     * With false the caller steps the run itself (POST …/step until "status" is no longer "open").
     */
    #[AdminRoute(path: '/datev/runs', methods: ['POST'], name: 'datev.runs.create', acl: 'datev:read')]
    public function createRun(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['kind', 'from', 'to', 'pdfs', 'debtors', 'background'], true)) {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }
        $kind = $body['kind'] ?? null;
        if (!\is_string($kind) || !isset(self::KIND_PRIVILEGE[$kind])) {
            $errors[] = ['field' => 'kind', 'code' => 'choice'];
        }
        $from = self::date($body['from'] ?? null);
        $to = self::date($body['to'] ?? null);
        if ($from === null) {
            $errors[] = ['field' => 'from', 'code' => 'format'];
        }
        if ($to === null) {
            $errors[] = ['field' => 'to', 'code' => 'format'];
        }
        foreach (['pdfs', 'debtors', 'background'] as $field) {
            if (isset($body[$field]) && !\is_bool($body[$field])) {
                $errors[] = ['field' => $field, 'code' => 'type'];
            }
        }
        if ($errors !== [] || !\is_string($kind) || $from === null || $to === null) {
            throw ProblemException::invalidFields($errors);
        }
        self::require($context, self::KIND_PRIVILEGE[$kind]);
        $settings = $this->store->load();
        $identity = $context->getIdentity();
        $userId = (int) ($identity->id ?? 0);
        try {
            $runId = $this->runs->create(
                $kind,
                $from,
                $to,
                \is_bool($body['pdfs'] ?? null) ? $body['pdfs'] : $settings->includePdfs,
                \is_bool($body['debtors'] ?? null) ? $body['debtors'] : $settings->includeDebtors,
                $context->getIntegrationTokenId() === null && $userId > 0 ? $userId : null,
                self::userName($context),
                null,
                ($body['background'] ?? true) === true,
            );
        } catch (DatevException $exception) {
            throw self::conflict($exception->getMessage(), $exception->reason);
        }

        return ResponseFactory::json($this->runs->present($this->runs->run($runId)), Response::HTTP_CREATED);
    }

    #[AdminRoute(path: '/datev/runs/{id}', methods: ['GET'], name: 'datev.runs.detail', acl: 'datev:read', requirements: self::ID)]
    public function run(Request $request): Response
    {
        return ResponseFactory::json($this->runs->present($this->find($request)));
    }

    /**
     * Processes the next documents of a run ({"limit": 1–500, default 100}). {"background": true} hands the run to the
     * background worker instead (again after it was stopped), {"background": false} takes it out.
     */
    #[AdminRoute(path: '/datev/runs/{id}/step', methods: ['POST'], name: 'datev.runs.step', acl: 'datev:read', requirements: self::ID)]
    public function step(Request $request, AdminApiContext $context): Response
    {
        $run = $this->find($request);
        self::require($context, self::KIND_PRIVILEGE[(string) $run['kind']] ?? 'finalize');
        $body = JsonBody::decode($request);
        if (\array_key_exists('background', $body)) {
            if (!\is_bool($body['background'])) {
                throw ProblemException::invalidFields([['field' => 'background', 'code' => 'type']]);
            }
            if ($run['status'] !== 'open') {
                throw self::conflict('Der Lauf ist beendet oder abgebrochen.', 'closed');
            }
            $this->runs->hand((int) $run['id'], $body['background']);

            return ResponseFactory::json(['processed' => 0] + $this->runs->present($this->runs->run((int) $run['id'])));
        }
        $limit = $body['limit'] ?? DatevRuns::DEFAULT_STEP;
        if (!\is_int($limit) || $limit < 1 || $limit > DatevRuns::MAX_STEP) {
            throw ProblemException::invalidFields([['field' => 'limit', 'code' => 'range']]);
        }
        try {
            $processed = $this->runs->step((int) $run['id'], $limit);
        } catch (DatevException $exception) {
            throw self::conflict($exception->getMessage(), $exception->reason);
        }

        return ResponseFactory::json(['processed' => $processed] + $this->runs->present($this->runs->run((int) $run['id'])));
    }

    #[AdminRoute(path: '/datev/runs/{id}/cancel', methods: ['POST'], name: 'datev.runs.cancel', acl: 'datev:read', requirements: self::ID)]
    public function cancel(Request $request, AdminApiContext $context): Response
    {
        $run = $this->find($request);
        self::require($context, self::KIND_PRIVILEGE[(string) $run['kind']] ?? 'finalize');
        try {
            $this->runs->cancel((int) $run['id'], self::userName($context));
        } catch (DatevException $exception) {
            throw self::conflict($exception->getMessage(), $exception->reason);
        }

        return ResponseFactory::json($this->runs->present($this->runs->run((int) $run['id'])));
    }

    /**
     * Documents of a run with bookings and messages: ?state=error,warning&page=1&limit=50. State "left" lists the
     * documents of the period that a final export does not contain.
     */
    #[AdminRoute(path: '/datev/runs/{id}/items', methods: ['GET'], name: 'datev.runs.items', acl: 'datev:read', requirements: self::ID, query: ['limit', 'page', 'state'])]
    public function items(Request $request): Response
    {
        $run = $this->find($request);
        $states = [];
        foreach (array_filter(explode(',', (string) $request->query->get('state', ''))) as $name) {
            $state = array_search($name, DatevRuns::STATE_NAMES, true);
            if ($state === false) {
                throw ProblemException::invalidFields([['field' => 'state', 'code' => 'choice']]);
            }
            $states[] = $state;
        }
        $page = self::intQuery($request, 'page', 1, 1, 100000);
        $limit = self::intQuery($request, 'limit', 50, 1, 500);
        $result = $this->runs->items((int) $run['id'], $states, $page, $limit);

        return ResponseFactory::json(['data' => $result['items'], 'total' => $result['total'], 'page' => $page, 'limit' => $limit]);
    }

    /**
     * File of a finished export run: extf (EXTF booking batch; further ones extf_2, …), positions (CSV with every position of the documents), pdfs (DATEV document package; further packages pdfs_2, …), xmls (ZIP with the e-invoices that are XML files of their own; further ones xmls_2, …), debtors (EXTF "Debitoren/Kreditoren"). Files of a final export are noted in the protocol.
     */
    #[AdminRoute(path: '/datev/runs/{id}/download/{file}', methods: ['GET'], name: 'datev.runs.file', acl: 'datev:export', requirements: self::FILE)]
    public function file(Request $request, AdminApiContext $context): Response
    {
        $run = $this->find($request);
        try {
            $file = $this->runs->file((int) $run['id'], (string) $request->attributes->get('file'));
        } catch (DatevException $exception) {
            throw ProblemException::notFound($exception->getMessage());
        }
        if (self::startsDownload($request)) {
            $this->details->downloaded((int) $run['id'], (string) $request->attributes->get('file'), self::userName($context));
        }
        $response = new BinaryFileResponse($file['path'], 200, ['Content-Type' => $file['type']], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file['name'], (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name']));

        return ResponseFactory::secure($response);
    }

    /**
     * Deletes a run with its files. A finished final export is kept (409 final_kept), deleting an open one is logged.
     */
    #[AdminRoute(path: '/datev/runs/{id}', methods: ['DELETE'], name: 'datev.runs.delete', acl: 'datev:export', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $run = $this->find($request);
        try {
            $this->runs->delete((int) $run['id'], self::userName($context));
        } catch (DatevException $exception) {
            throw self::conflict($exception->getMessage(), $exception->reason);
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsPayload(DatevSettings $settings): array
    {
        $defaults = [];
        foreach (ChartOfAccounts::CHARTS as $chart) {
            $defaults[$chart] = ChartOfAccounts::defaults($chart);
        }

        return [
            'settings' => $settings->toArray(),
            'defaults' => $defaults,
            'sources' => [ChartOfAccounts::SKR03 => ChartOfAccounts::SOURCE_SKR03, ChartOfAccounts::SKR04 => ChartOfAccounts::SOURCE_SKR04],
            'slots' => ['purposes' => AccountSlots::PURPOSES, 'cases' => AccountSlots::CASES],
            'missingSettings' => DatevStatus::missingSettings($settings),
            'missingAccounts' => DatevStatus::missingAccounts($settings),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function find(Request $request): array
    {
        try {
            return $this->runs->run((int) $request->attributes->get('id'));
        } catch (DatevException) {
            throw ProblemException::notFound('Unknown run.');
        }
    }

    /**
     * @param callable(int): array<string, mixed> $work
     *
     * @return array<string, mixed>
     */
    private function ofExport(callable $work, Request $request): array
    {
        try {
            return $work((int) $request->attributes->get('id'));
        } catch (DatevException $exception) {
            throw ProblemException::notFound($exception->getMessage());
        }
    }

    /**
     * A continued download is not a new one.
     */
    private static function startsDownload(Request $request): bool
    {
        return !$request->headers->has('Range') || str_starts_with((string) $request->headers->get('Range'), 'bytes=0-');
    }

    private static function require(AdminApiContext $context, string $privilege): void
    {
        if (!$context->isAllowed('datev', $privilege)) {
            throw ProblemException::forbidden(sprintf('Privilege "datev:%s" required.', $privilege));
        }
    }

    private static function userName(AdminApiContext $context): string
    {
        $identity = $context->getIdentity();
        $name = (string) ($identity->name ?? $identity->username ?? '');

        return $context->getIntegrationTokenId() !== null ? 'API-Token ' . $context->getIntegrationTokenId() . ($name !== '' ? ' (' . $name . ')' : '') : $name;
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (!\is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function intQuery(Request $request, string $name, int $default, int $min, int $max): int
    {
        $value = $request->query->get($name);
        if ($value === null || $value === '') {
            return $default;
        }
        if (!\is_string($value) || preg_match('/^\d+$/', $value) !== 1 || (int) $value < $min || (int) $value > $max) {
            throw ProblemException::invalidFields([['field' => $name, 'code' => 'range']]);
        }

        return (int) $value;
    }

    private static function conflict(string $detail, string $code): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code]);
    }
}
