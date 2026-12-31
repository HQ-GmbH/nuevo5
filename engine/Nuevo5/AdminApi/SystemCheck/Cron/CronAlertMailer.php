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

namespace Nuevo5\AdminApi\SystemCheck\Cron;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\Components\Webserver\WebserverProtectionCheck;
use RuntimeException;
use Shopware\Bundle\MailBundle\Service\Filter\AdministrativeMailFilter;
use Shopware_Components_Config;
use Zend_Mail_Transport_Abstract;

/**
 * Mails of the warning, in the language of the main shop. The texts are fixed: a warning must arrive although a mail
 * template is broken. No error texts of jobs in them, these may contain data of customers.
 *
 * @phpstan-import-type Problem from CronWatch
 */
class CronAlertMailer
{
    /**
     * Used instead of the transport of the shop, for tests.
     */
    public ?Zend_Mail_Transport_Abstract $transport = null;

    /**
     * @param Closure(): ?Enlight_Components_Mail $mail not before a mail is sent: it connects to the mail server
     */
    public function __construct(
        private readonly Closure $mail,
        private readonly Connection $connection,
        private readonly WebserverProtectionCheck $webserver,
        private readonly Shopware_Components_Config $config,
        private readonly AdminPaths $paths,
    ) {
    }

    /**
     * @param list<string>                                                                                                                                                              $recipients
     * @param list<array{key: string, type: string, jobId: int, jobName: array{de: string, en: string}|null, detail: string|null, since: string|null, count: int, firstSeenAt: string}> $problems
     */
    public function warning(array $recipients, array $problems, bool $reminder, DateTimeImmutable $now): void
    {
        $t = $this->texts();
        $language = $this->isGerman() ? 'de' : 'en';
        $lines = [$t['intro'], ''];
        foreach ($problems as $problem) {
            $lines[] = '- ' . strtr($t['problem'][$problem['type']], [
                '{job}' => $problem['jobName'][$language] ?? '',
                '{count}' => (string) $problem['count'],
                '{since}' => $problem['since'] !== null ? $this->time($problem['since']) : $t['never'],
            ]);
            $lines[] = '  ' . strtr($t['noticed'], ['{time}' => $this->time($problem['firstSeenAt'])]);
            $lines[] = '  ' . $t['step'][$problem['type']];
            $lines[] = '';
        }
        $lines[] = $t['link'];
        $this->send($recipients, $reminder ? $t['subjectReminder'] : $t['subject'], $lines, $now);
    }

    /**
     * @param list<string> $recipients
     */
    public function resolved(array $recipients, DateTimeImmutable $now): void
    {
        $t = $this->texts();
        $this->send($recipients, $t['subjectResolved'], [$t['resolved'], '', $t['link']], $now);
    }

    /**
     * Sent before the warning is switched on, and as a test.
     *
     * @param list<string> $recipients
     */
    public function confirmation(array $recipients, DateTimeImmutable $now): void
    {
        $t = $this->texts();
        $this->send($recipients, $t['subjectConfirmation'], [$t['confirmation'], '', $t['link']], $now);
    }

    /**
     * @param list<string> $recipients
     * @param list<string> $lines
     */
    private function send(array $recipients, string $subject, array $lines, DateTimeImmutable $now): void
    {
        $template = ($this->mail)();
        if ($template === null) {
            throw new RuntimeException('The shop has no mail transport.');
        }
        $mail = clone $template;
        $shop = preg_replace('/\s+/', ' ', trim((string) $this->config->get('shopName'))) ?: (string) $this->webserver->baseUrl();
        $lines[] = $this->webserver->baseUrl() . '/' . $this->paths->getAdminPath() . '/system-checks?tab=cron';
        $lines[] = '';
        $lines[] = $shop . ', ' . $this->time($now->format('Y-m-d H:i:s'));
        $mail->setFrom((string) $this->config->get('mail'), $shop);
        $mail->setSubject('[' . $shop . '] ' . $subject);
        $mail->setBodyText(implode("\n", $lines) . "\n");
        foreach ($recipients as $recipient) {
            $mail->addTo($recipient);
        }
        // Keeps the warning out of the mail log, which is for mails to customers
        $mail->setAssociation(AdministrativeMailFilter::ADMINISTRATIVE_MAIL, true);
        $mail->send($this->transport);
    }

    private function time(string $stored): string
    {
        return (new DateTimeImmutable($stored))->format($this->isGerman() ? 'd.m.Y H:i' : 'Y-m-d H:i');
    }

    private function isGerman(): bool
    {
        $locale = $this->connection->fetchOne('SELECT l.locale FROM s_core_shops s JOIN s_core_locales l ON l.id = s.locale_id WHERE s.`default` = 1 AND s.main_id IS NULL ORDER BY s.id LIMIT 1');

        return !\is_string($locale) || str_starts_with($locale, 'de');
    }

    /**
     * @return array{subject: string, subjectReminder: string, subjectResolved: string, subjectConfirmation: string, intro: string, noticed: string, never: string, link: string, resolved: string, confirmation: string, problem: array<string, string>, step: array<string, string>}
     */
    private function texts(): array
    {
        if ($this->isGerman()) {
            return [
                'subject' => 'Problem mit den Cronjobs',
                'subjectReminder' => 'Erinnerung: Problem mit den Cronjobs besteht weiter',
                'subjectResolved' => 'Die Cronjobs laufen wieder',
                'subjectConfirmation' => 'Warnung bei stehenden Cronjobs',
                'intro' => 'In deinem Shop gibt es ein Problem mit den Cronjobs. Sie erledigen Aufgaben im Hintergrund, z. B. E-Mails, Bestände und Suchindex.',
                'noticed' => 'Bemerkt: {time}',
                'never' => 'noch nie',
                'link' => 'Einzelheiten im Backend:',
                'resolved' => 'Die gemeldeten Probleme mit den Cronjobs bestehen nicht mehr. Du musst nichts tun.',
                'confirmation' => 'Diese E-Mail bestätigt, dass Warnungen bei stehenden Cronjobs an diese Adresse ankommen. Du musst nichts tun.',
                'problem' => [
                    CronWatch::CRON => 'Es startet kein Cronjob mehr. Letzter Start: {since}. Überfällig: {count}.',
                    CronWatch::NOT_SET_UP => 'Die Cronjobs sind noch nicht eingerichtet: Der Server hat sie noch nie aufgerufen.',
                    CronWatch::LONG => 'Der Cronjob „{job}“ arbeitet seit {since} und wird nicht fertig.',
                    CronWatch::STARVING => 'Einige Cronjobs kommen nicht an die Reihe, obwohl andere starten. Überfällig: {count}, der älteste seit {since}.',
                    CronWatch::STUCK => 'Der Cronjob „{job}“ wurde abgebrochen und startet nicht wieder. Letzter Start: {since}.',
                    CronWatch::DISABLED => 'Der Cronjob „{job}“ wurde nach einem Fehler abgeschaltet. Letzter Start: {since}.',
                    CronWatch::FAILED => 'Der Cronjob „{job}“ endet mit einem Fehler. Letzter Start: {since}.',
                    CronWatch::BACKGROUND => 'Die Hintergrundverarbeitung steht: Massenbearbeitung, Import und Export gehen nicht weiter.',
                ],
                'step' => [
                    CronWatch::CRON => 'Prüfe, ob der Server den Cronjob-Aufruf des Shops noch startet, oder frag deinen Hoster.',
                    CronWatch::NOT_SET_UP => 'Richte den Aufruf auf dem Server ein. Die Anleitung steht im Backend unter „Cronjobs“.',
                    CronWatch::LONG => 'Prüfe auf dem Server, ob der Prozess hängt.',
                    CronWatch::STARVING => 'Prüfe, ob ein anderer Cronjob jedes Mal mit einem Fehler endet und so die übrigen aufhält.',
                    CronWatch::STUCK => 'Öffne den Cronjob im Backend und gib ihn wieder frei.',
                    CronWatch::DISABLED => 'Sieh dir den Fehler im Backend an und schalte den Cronjob danach wieder ein.',
                    CronWatch::FAILED => 'Sieh dir den Fehler im Backend an.',
                    CronWatch::BACKGROUND => 'Prüfe im Backend den Cronjob „Hintergrundverarbeitung“.',
                ],
            ];
        }

        return [
            'subject' => 'Problem with the cron jobs',
            'subjectReminder' => 'Reminder: the problem with the cron jobs still exists',
            'subjectResolved' => 'The cron jobs are running again',
            'subjectConfirmation' => 'Warning if the cron jobs stop',
            'intro' => 'There is a problem with the cron jobs of your shop. They do work in the background, e.g. e-mails, stock and the search index.',
            'noticed' => 'Noticed: {time}',
            'never' => 'never',
            'link' => 'Details in the backend:',
            'resolved' => 'The reported problems with the cron jobs are over. You do not need to do anything.',
            'confirmation' => 'This e-mail confirms that warnings about stopped cron jobs arrive at this address. You do not need to do anything.',
            'problem' => [
                CronWatch::CRON => 'No cron job starts any more. Last start: {since}. Overdue: {count}.',
                CronWatch::NOT_SET_UP => 'The cron jobs are not set up yet: the server has never called them.',
                CronWatch::LONG => 'The cron job "{job}" has been working since {since} and does not finish.',
                CronWatch::STARVING => 'Some cron jobs never get their turn although others start. Overdue: {count}, the oldest since {since}.',
                CronWatch::STUCK => 'The cron job "{job}" was interrupted and does not start again. Last start: {since}.',
                CronWatch::DISABLED => 'The cron job "{job}" was switched off after an error. Last start: {since}.',
                CronWatch::FAILED => 'The cron job "{job}" ends with an error. Last start: {since}.',
                CronWatch::BACKGROUND => 'The background processing has stopped: mass editing, import and export do not continue.',
            ],
            'step' => [
                CronWatch::CRON => 'Check whether the server still starts the cron call of the shop, or ask your hosting provider.',
                CronWatch::NOT_SET_UP => 'Set up the call on the server. The instructions are in the backend under "Cron jobs".',
                CronWatch::LONG => 'Check on the server whether the process hangs.',
                CronWatch::STARVING => 'Check whether another cron job ends with an error every time and so holds up the others.',
                CronWatch::STUCK => 'Open the cron job in the backend and release it.',
                CronWatch::DISABLED => 'Look at the error in the backend and then switch the cron job on again.',
                CronWatch::FAILED => 'Look at the error in the backend.',
                CronWatch::BACKGROUND => 'Check the cron job "Background processing" in the backend.',
            ],
        ];
    }
}
