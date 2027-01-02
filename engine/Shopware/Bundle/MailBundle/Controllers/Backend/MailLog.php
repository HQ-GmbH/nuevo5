<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\MailBundle\Controllers\Backend;

use Doctrine\DBAL\ArrayParameterType;
use Enlight_Components_Mail;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailLog\MailContent;
use Nuevo5\AdminApi\MailLog\MailResender;
use Nuevo5\Components\Acl\EntityAccess;
use Shopware\Bundle\MailBundle\Service\Filter\MailFilterInterface;
use Shopware\Bundle\MailBundle\Service\LogEntryMailBuilder;
use Shopware\Components\CacheManager;
use Shopware\Components\ConfigWriter;
use Shopware\Components\Model\QueryBuilder;
use Shopware\Models\Mail\Log;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;
use Shopware_Controllers_Backend_Application;
use Traversable;

/**
 * @extends Shopware_Controllers_Backend_Application<Log>
 */
class MailLog extends Shopware_Controllers_Backend_Application
{
    public const CONFIG_KEY_MAILLOG_ACTIVE = 'mailLogActive';
    public const CONFIG_KEY_MAILLOG_ACTIVE_FILTERS = 'mailLogActiveFilters';
    public const CONFIG_KEY_MAILLOG_MAX_AGE = 'mailLogCleanupMaximumAgeInDays';

    public const JOIN_ALIAS_ORDER = 'o';
    public const JOIN_ALIAS_RECIPIENTS = 'r';

    public const SNIPPET_NAMESPACE = 'backend/mail_log/filters';

    /**
     * Snippets for the error codes of {@see MailResender::addresses()}
     */
    private const RECIPIENT_ERRORS = [
        'required' => ['resend_mail_no_recipient', 'Please enter at least one recipient.'],
        'too_many' => ['resend_mail_too_many', 'A mail can be sent to %d recipients at most.'],
        'address' => ['resend_mail_invalid_address', 'One of the email addresses is not valid.'],
    ];

    /**
     * {@inheritdoc}
     */
    protected $model = Log::class;

    /**
     * {@inheritdoc}
     */
    protected $alias = 'mailLog';

    /**
     * @var LogEntryMailBuilder
     */
    protected $mailBuilder;

    /**
     * @var Shopware_Components_Config
     */
    protected $config;

    /**
     * @var ConfigWriter
     */
    protected $writer;

    /**
     * @var CacheManager
     */
    protected $cacheManager;

    /**
     * @var Traversable
     */
    protected $filters;

    /**
     * @var Shopware_Components_Snippet_Manager
     */
    private $snippetManager;

    public function __construct(
        LogEntryMailBuilder $mailBuilder,
        Shopware_Components_Config $config,
        ConfigWriter $writer,
        CacheManager $cacheManager,
        Shopware_Components_Snippet_Manager $snippetManager,
        Traversable $filters
    ) {
        $this->mailBuilder = $mailBuilder;
        $this->config = $config;
        $this->writer = $writer;
        $this->cacheManager = $cacheManager;
        $this->snippetManager = $snippetManager;
        $this->filters = $filters;
    }

    /**
     * {@inheritdoc}
     */
    public function listAction(): void
    {
        parent::listAction();
        $this->View()->assign('data', $this->withMaskedContent((array) $this->View()->getAssign('data')));
    }

    /**
     * {@inheritdoc}
     */
    public function detailAction(): void
    {
        parent::detailAction();
        $mail = (array) $this->View()->getAssign('data');
        $this->View()->assign('data', isset($mail['id']) ? $this->withMaskedContent([$mail])[0] : $mail);
    }

    /**
     * {@inheritdoc}
     */
    public function createAction(): void
    {
        $this->View()->assign([
            'success' => false,
            'data' => [
                'message' => 'Creating log entries via the backend module is disabled.',
            ],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function updateAction(): void
    {
        $this->View()->assign([
            'success' => false,
            'data' => [
                'message' => 'Changing log entries via the backend module is disabled.',
            ],
        ]);
    }

    public function resendMailAction(int $id, array $recipients): void
    {
        $view = $this->View();
        $baseEntry = $this->getRepository()->find($id);

        if (!($baseEntry instanceof Log)) {
            $view->assign([
                'success' => false,
                'data' => null,
                'message' => $this->snippetManager->getNamespace('backend/mail_log/main')->get('resend_mail_error_text', 'The mail could not be sent.'),
            ]);

            return;
        }

        try {
            $addresses = MailResender::addresses(array_map(
                static fn ($recipient): string => \is_array($recipient) ? (string) ($recipient['mailAddress'] ?? '') : '',
                array_values($recipients)
            ));
        } catch (ProblemException $problem) {
            [$snippet, $default] = self::RECIPIENT_ERRORS[$problem->toArray()['errors'][0]['code'] ?? ''] ?? self::RECIPIENT_ERRORS['address'];
            $view->assign([
                'success' => false,
                'message' => sprintf($this->snippetManager->getNamespace('backend/mail_log/main')->get($snippet, $default), MailResender::MAX_RECIPIENTS),
            ]);

            return;
        }

        if (!MailResender::mayBeSentTo($baseEntry, $addresses)) {
            $view->assign([
                'success' => false,
                'message' => $this->snippetManager->getNamespace('backend/mail_log/main')->get('resend_mail_secret_links', 'The mail has personal links. It can only be sent to its original recipients.'),
            ]);

            return;
        }

        /** @var Enlight_Components_Mail $mail */
        $mail = $this->mailBuilder->build($baseEntry);
        $mail->clearRecipients();
        $mail->addTo($addresses);
        $mail->send();

        $view->assign([
            'success' => true,
            'data' => null,
        ]);
    }

    public function getConfigAction(): void
    {
        $configKeys = [
            self::CONFIG_KEY_MAILLOG_ACTIVE,
            self::CONFIG_KEY_MAILLOG_MAX_AGE,
            self::CONFIG_KEY_MAILLOG_ACTIVE_FILTERS,
        ];

        $values = [];

        foreach ($configKeys as $key) {
            $values[$key] = $this->config->get($key);
        }

        $this->View()->assign([
            'success' => true,
            'data' => $values,
        ]);
    }

    public function saveConfigAction(bool $mailLogActive, array $mailLogActiveFilters, int $mailLogCleanupMaximumAgeInDays): void
    {
        $this->writer->save(self::CONFIG_KEY_MAILLOG_ACTIVE, $mailLogActive);
        $this->writer->save(self::CONFIG_KEY_MAILLOG_ACTIVE_FILTERS, $mailLogActiveFilters);
        $this->writer->save(self::CONFIG_KEY_MAILLOG_MAX_AGE, $mailLogCleanupMaximumAgeInDays);

        $this->cacheManager->clearConfigCache();

        $this->View()->assign([
            'success' => true,
            'data' => null,
        ]);
    }

    public function getFiltersAction(): void
    {
        $filters = [];
        $snippets = $this->snippetManager->getNamespace(self::SNIPPET_NAMESPACE);

        /** @var MailFilterInterface $filter */
        foreach ($this->filters as $filter) {
            $filters[] = [
                'label' => $snippets->get($filter->getName()),
                'name' => $filter->getName(),
            ];
        }

        $this->View()->assign([
            'success' => true,
            'data' => $filters,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    protected function initAcl()
    {
        $this->addAclPermission('index', 'read', 'Insufficient permissions');
        $this->addAclPermission('load', 'read', 'Insufficient permissions');
        $this->addAclPermission('list', 'read', 'Insufficient permissions');
        $this->addAclPermission('detail', 'read', 'Insufficient permissions');
        $this->addAclPermission('create', 'manage', 'Insufficient permissions');
        $this->addAclPermission('update', 'manage', 'Insufficient permissions');
        $this->addAclPermission('delete', 'manage', 'Insufficient permissions');
        $this->addAclPermission('resendMail', 'resend', 'Insufficient permissions');
        $this->addAclPermission('getConfig', 'manage', 'Insufficient permissions');
        $this->addAclPermission('getFilters', 'manage', 'Insufficient permissions');
        $this->addAclPermission('saveConfig', 'manage', 'Insufficient permissions');
    }

    /**
     * {@inheritdoc}
     */
    protected function getFilterConditions($filters, $model, $alias, $whiteList = [])
    {
        $filters = EntityAccess::removeSecretConditions(Log::class, $filters);
        $conditions = parent::getFilterConditions($filters, $model, $alias, $whiteList);

        $handledAllFilters = \count($conditions) >= \count($filters);

        // Enable searching for recipients
        foreach ($filters as $filter) {
            if ($filter['property'] === 'search') {
                $value = $this->formatSearchValue($filter['value'], ['type' => 'text']);

                $conditions[] = [
                    'property' => self::JOIN_ALIAS_RECIPIENTS . '.mailAddress',
                    'operator' => 'OR',
                    'value' => $value,
                ];
            }
        }

        // Simple check to see if there were any filter conditions which couldn't be handled by the parent method
        if ($handledAllFilters) {
            return $conditions;
        }

        $fields = $this->getModelFields($this->model);

        foreach ($filters as $filter) {
            $property = $filter['property'];

            // The property can already be filtered correctly if it is available via getModelFields
            if (\array_key_exists($property, $fields)) {
                continue;
            }

            if ($property === 'recipients') {
                $property = self::JOIN_ALIAS_RECIPIENTS . '.id';
            } elseif ($property === 'order') {
                $property = self::JOIN_ALIAS_ORDER . '.id';
            }

            $condition = [
                'property' => $property,
                'operator' => $filter['operator'],
                'value' => $filter['value'],
            ];
            if (isset($filter['expression'])) {
                $condition['expression'] = $filter['expression'];
            }

            $conditions[] = $condition;
        }

        return $conditions;
    }

    /**
     * {@inheritdoc}
     */
    protected function getListQuery(): QueryBuilder
    {
        $builder = parent::getListQuery();

        $builder->leftJoin('mailLog.order', self::JOIN_ALIAS_ORDER)
            ->leftJoin('mailLog.recipients', self::JOIN_ALIAS_RECIPIENTS)
            ->addSelect([self::JOIN_ALIAS_ORDER, self::JOIN_ALIAS_RECIPIENTS]);

        return $builder;
    }

    /**
     * {@inheritdoc}
     */
    protected function getDetailQuery($id): QueryBuilder
    {
        $builder = parent::getDetailQuery($id);

        $builder->leftJoin('mailLog.order', self::JOIN_ALIAS_ORDER)
            ->leftJoin('mailLog.recipients', self::JOIN_ALIAS_RECIPIENTS)
            ->addSelect([self::JOIN_ALIAS_ORDER, self::JOIN_ALIAS_RECIPIENTS]);

        return $builder;
    }

    /**
     * The content is no field for lists and searches (EntityAccess), the module shows it like the new backend.
     *
     * @param array<array-key, array<string, mixed>> $mails
     *
     * @return array<array-key, array<string, mixed>>
     */
    private function withMaskedContent(array $mails): array
    {
        if ($mails === []) {
            return [];
        }
        $contents = array_column($this->getManager()->createQueryBuilder()
            ->select(['log.id', 'log.contentHtml', 'log.contentText'])
            ->from(Log::class, 'log')
            ->where('log.id IN (:ids)')
            ->setParameter('ids', array_column($mails, 'id'), ArrayParameterType::INTEGER)
            ->getQuery()
            ->getArrayResult(), null, 'id');

        return array_map(static fn (array $mail): array => array_merge($mail, [
            'contentHtml' => MailContent::html((string) ($contents[$mail['id']]['contentHtml'] ?? '')),
            'contentText' => mb_scrub(MailContent::text((string) ($contents[$mail['id']]['contentText'] ?? '')), 'UTF-8'),
        ]), $mails);
    }
}
