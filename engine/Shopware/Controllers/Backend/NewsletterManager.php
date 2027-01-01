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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query;
use Nuevo5\AdminApi\Form\MailTemplateInput;
use Nuevo5\AdminApi\Newsletter\NewsletterDetails;
use Nuevo5\AdminApi\Newsletter\NewsletterElements;
use Nuevo5\AdminApi\Newsletter\NewsletterRuns;
use Nuevo5\Components\Acl\EntityAccess;
use Nuevo5\Components\Dbal\RequestedSorting;
use Nuevo5\Components\Model\FieldNames;
use Nuevo5\Components\Newsletter\NewsletterDeliveries;
use Nuevo5\Components\Newsletter\NewsletterRecipients;
use Nuevo5\Components\Newsletter\NewsletterVouchers;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Newsletter\Address;
use Shopware\Models\Newsletter\Container;
use Shopware\Models\Newsletter\Group;
use Shopware\Models\Newsletter\Newsletter;
use Shopware\Models\Newsletter\Repository;
use Shopware\Models\Newsletter\Sender;

class Shopware_Controllers_Backend_NewsletterManager extends Shopware_Controllers_Backend_ExtJs
{
    // Used to store a reference to the newsletter repository
    protected $campaignsRepository;

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Helper Method to get access to the campaigns repository.
     *
     * @return Repository
     */
    public function getCampaignsRepository()
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        if ($this->campaignsRepository === null) {
            $this->campaignsRepository = $this->get('models')->getRepository(Newsletter::class);
        }

        return $this->campaignsRepository;
    }

    /**
     * Gets a list of the custom newsletter groups (s_campaigns_groups)
     */
    public function getNewsletterGroupsAction()
    {
        $filter = $this->Request()->getParam('filter');
        $sort = $this->Request()->getParam('sort');
        $limit = $this->Request()->getParam('limit', 10);
        $offset = $this->Request()->getParam('start', 0);

        $query = $this->getCampaignsRepository()->getListGroupsQuery($filter, $sort, $limit, $offset);
        $total = $this->get('models')->getQueryCount($query);
        $groups = $query->getArrayResult();

        $this->View()->assign([
            'success' => true,
            'data' => $groups,
            'total' => $total,
        ]);
    }

    /**
     * Create a new recipient
     */
    public function createRecipientAction()
    {
        $email = $this->Request()->getParam('email');
        $groupId = $this->Request()->getParam('groupId');

        if ($email === null || $groupId === null) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/mail_and_group_missing', 'Email and groupId needed'),
            ]);

            return;
        }

        // nuevo5: same rules as in the new backend
        $email = trim((string) $email);
        $error = $this->getRecipientError($email, (int) $groupId);
        if ($error !== null) {
            $this->View()->assign(['success' => false, 'message' => $error]);

            return;
        }

        $model = new Address();
        $model->setGroupId($groupId);
        $model->setEmail($email);
        $model->setIsCustomer(false);
        $this->get('models')->persist($model);
        $this->get('models')->flush();

        $this->View()->assign(['success' => true, 'data' => $this->get('models')->toArray($model)]);
    }

    /**
     * Will return a handy list of custom newsletter groups and number of recipients
     * Right now SQL is used, as we need to join different tables depending on address.customer
     * todo@dn: Doctrinify
     */
    public function getGroupsAction()
    {
        $filter = $this->Request()->getParam('filter');
        $sort = $this->Request()->getParam('sort');
        $limit = (int) $this->Request()->getParam('limit', 10);
        $offset = (int) $this->Request()->getParam('start', 0);

        // The grid sends the field of its grouping as well, the chosen column comes last
        $sortings = RequestedSorting::of($sort, ['name' => '`name`', 'number' => '`number`', 'internalId' => '`internalId`']);
        $order = end($sortings) ?: ['column' => '`name`', 'direction' => 'ASC'];

        $sql = 'SELECT SQL_CALC_FOUND_ROWS * FROM
        (SELECT campaignGroup.id as internalId, COUNT(groupID) as number, campaignGroup.name, NULL as groupkey, FALSE as isCustomerGroup
            FROM s_campaigns_mailaddresses as addresses
            JOIN s_campaigns_groups AS campaignGroup ON groupID = campaignGroup.id
            WHERE customer=0
            GROUP BY groupID
        UNION
            SELECT campaignGroup.id as internalId, 0 as number, campaignGroup.name, NULL as groupkey, FALSE as isCustomerGroup
            FROM s_campaigns_groups campaignGroup
            WHERE NOT EXISTS
            (
                SELECT groupID
                FROM s_campaigns_mailaddresses addresses
                WHERE addresses.groupID = campaignGroup.id
            )
        UNION
            SELECT campaignGroup.id as internalId, COUNT(customergroup) as number, campaignGroup.description, campaignGroup.groupkey as groupkey, TRUE as isCustomerGroup
            FROM s_campaigns_mailaddresses as addresses
            LEFT JOIN s_user as users ON users.email = addresses.email
            JOIN s_core_customergroups AS campaignGroup ON users.customergroup = campaignGroup.groupkey
            WHERE customer=1
            GROUP BY campaignGroup.groupkey) as t
            ORDER BY isCustomerGroup, ' . $order['column'] . ' ' . $order['direction'] . ' LIMIT :limit OFFSET :offset';

        /** @var Connection $db */
        $db = $this->get(Connection::class);

        try {
            $query = $db->prepare($sql);
            $query->bindValue('limit', $limit, ParameterType::INTEGER);
            $query->bindValue('offset', $offset, ParameterType::INTEGER);
            $result = $query->executeQuery();

            $this->View()->assign([
                'success' => true,
                'data' => $result->fetchAllAssociative(),
                'total' => $db->fetchOne('SELECT FOUND_ROWS()'),
            ]);
        } catch (DBALException $exception) {
            $this->View()->assign([
                'success' => false,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Updates an existing recipient, e.g. to change it's group
     */
    public function updateRecipientAction()
    {
        $id = $this->Request()->getParam('id');
        $email = $this->Request()->getParam('email');
        $groupId = $this->Request()->getParam('groupId');

        if ($id === null || $email === null || $groupId === null) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/id_group_and_email_need', 'Id, groupId and email needed'),
            ]);

            return;
        }

        $newsletter = $this->get('models')->find(Address::class, $id);
        if ($newsletter === null) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_recipient', 'Recipient not found'),
            ]);

            return;
        }

        // nuevo5: checked only if something changes, old entries stay editable
        $email = trim((string) $email);
        $newAddress = $email !== $newsletter->getEmail();
        $newGroup = (int) $groupId !== (int) $newsletter->getGroupId();
        $error = $newAddress || $newGroup ? $this->getRecipientError($email, (int) $groupId, (int) $id, $newAddress, $newGroup) : null;
        if ($error !== null) {
            $this->View()->assign(['success' => false, 'message' => $error]);

            return;
        }

        $newsletter->setEmail($email);
        $newsletter->setGroupId($groupId);

        $this->get('models')->persist($newsletter);
        $this->get('models')->flush();

        $this->View()->assign(['success' => true, 'data' => $this->get('models')->toArray($newsletter)]);
    }

    /**
     * Removes a newsletters
     */
    public function deleteNewsletterAction()
    {
        $id = $this->Request()->getParam('id');
        if ($id === null) {
            $this->View()->assign([
                'success' => false,
                'message' => 'No ID passed',
            ]);

            return;
        }

        $model = $this->get('models')->find(Newsletter::class, $id);
        if (!$model instanceof Newsletter) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_newsletter', 'Newsletter not found'),
            ]);

            return;
        }

        $this->get('models')->remove($model);
        $this->get('models')->flush();
        $this->get(NewsletterDeliveries::class)->forget((int) $id);

        $this->View()->assign([
            'success' => true,
        ]);
    }

    /**
     * Deletes a given recipient group
     */
    public function deleteRecipientGroupAction()
    {
        $groups = $this->Request()->getParam('recipientGroup', [['internalId' => $this->Request()->getParam('internalId')]]);

        if (empty($groups)) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_id_passed', 'No ID passed'),
            ]);

            return;
        }
        // Iterate over the given senders and delete them
        foreach ($groups as $group) {
            $id = $group['internalId'];

            if (empty($id)) {
                continue;
            }

            $model = $this->get('models')->find(Group::class, $id);

            if (!$model instanceof Group) {
                continue;
            }
            $this->get('models')->remove($model);
        }

        $this->get('models')->flush();

        $this->View()->assign(['success' => true]);
    }

    /**
     * Deletes a given recipient
     */
    public function deleteRecipientAction()
    {
        $recipients = $this->Request()->getParam('recipient', [['id' => $this->Request()->getParam('id')]]);

        if (empty($recipients)) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_id_passed', 'No ID passed'),
            ]);

            return;
        }

        // Iterate over the given senders and delete them
        foreach ($recipients as $recipient) {
            $id = $recipient['id'];

            if (empty($id)) {
                continue;
            }

            $model = $this->get('models')->find(Address::class, $id);

            if (!$model instanceof Address) {
                continue;
            }
            $this->get('models')->remove($model);
        }

        $this->get('models')->flush();

        $this->View()->assign(['success' => true]);
    }

    /**
     * Deletes a given sender
     */
    public function deleteSenderAction()
    {
        $senders = $this->Request()->getParam('sender', [['id' => $this->Request()->getParam('id')]]);

        if (empty($senders)) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_id_passed', 'No ID passed'),
            ]);

            return;
        }

        // Iterate over the given senders and delete them
        foreach ($senders as $sender) {
            $id = $sender['id'];

            if (empty($id)) {
                continue;
            }

            $model = $this->get('models')->find(Sender::class, $id);

            if (!$model instanceof Sender) {
                continue;
            }
            $this->get('models')->remove($model);
        }

        $this->get('models')->flush();

        $this->View()->assign(['success' => true]);
    }

    /**
     * Create a new newsletter model from passed data
     */
    public function createNewsletterAction()
    {
        $data = FieldNames::canonical(Newsletter::class, $this->Request()->getParams());
        if (empty($data)) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_data_passed', 'No data passed'),
            ]);

            return;
        }

        $data['groups'] = $this->serializeGroup($data['groups']);
        $data['date'] = new DateTime();

        // Flatten the newsletter->containers->text field: Each container as only one text-field
        foreach ($data['containers'] as $key => $value) {
            $data['containers'][$key]['text'] = $data['containers'][$key]['text'][0];
        }

        $model = new Newsletter();
        $model->fromArray($data);

        $error = $this->saveNewsletter($model);
        if ($error !== null) {
            $this->View()->assign(['success' => false, 'message' => $error]);

            return;
        }

        $data = [
            'id' => $model->getId(),
        ];

        $this->View()->assign(['success' => true, 'data' => $data]);
    }

    /**
     * Update an existing newsletter model from passed data
     */
    public function updateNewsletterAction()
    {
        $id = $this->Request()->getParam('id');
        if ($id === null) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_id_passed', 'No ID passed'),
            ]);

            return;
        }

        $data = FieldNames::canonical(Newsletter::class, $this->Request()->getParams());
        if (empty($data)) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_data_passed', 'No data passed'),
            ]);

            return;
        }

        if (!isset($data['timedDelivery'])) {
            $data['timedDelivery'] = null;
        }

        // First of all get rid of the old containers and text fields
        $model = $this->get('models')->find(Newsletter::class, $id);
        if (!$model instanceof Newsletter) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_newsletter', 'Newsletter not found'),
            ]);

            return;
        }

        // The editor only has the text: articles, vouchers and contents of plugins stay as they are, and in their order
        $textId = $this->get(NewsletterDetails::class)->text((int) $id)['id'] ?? null;
        $data['containers'] = \array_slice($data['containers'], 0, 1);
        unset($data['containers'][0]['id']);
        if ($textId !== null) {
            unset($data['containers'][0]['position'], $data['containers'][0]['value'], $data['containers'][0]['description']);
            $data['containers'][0]['id'] = $textId;
        }

        // Flatten the newsletter->containers->text field: Each container as only one text-field
        foreach ($data['containers'] as $key => $value) {
            $data['containers'][$key]['text'] = $data['containers'][$key]['text'][0];
        }

        // Don't touch the date
        unset($data['date'], $data['locked']);
        $data['groups'] = $this->serializeGroup($data['groups']);

        $model = $this->get('models')->find(Newsletter::class, $id);

        if (!$model instanceof Newsletter) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_newsletter', 'Newsletter not found'),
            ]);

            return;
        }

        // nuevo5: the client counts the unconfirmed addresses, too
        if ($this->isConfirmedOnly((int) $id)) {
            unset($data['recipients']);
        }

        $model->fromArray($data);

        $error = $this->saveNewsletter($model);
        if ($error !== null) {
            $this->View()->assign(['success' => false, 'message' => $error]);

            return;
        }

        $this->View()->assign(['success' => true, 'data' => ['id' => $model->getId()]]);
    }

    /**
     * Creates a new custom newsletter group
     */
    public function createNewsletterGroupAction()
    {
        $data = $this->Request()->getParams();

        $groupModel = new Shopware\Models\Newsletter\Group();
        $groupModel->fromArray($data);
        $this->get('models')->persist($groupModel);
        $this->get('models')->flush();

        $this->View()->assign(['success' => true]);
    }

    /**
     * Create a new sender
     */
    public function createSenderAction()
    {
        $data = $this->Request()->getParams();

        $senderModel = new Shopware\Models\Newsletter\Sender();
        $senderModel->fromArray($data);
        $this->get('models')->persist($senderModel);
        $this->get('models')->flush();

        $this->View()->assign(['success' => true]);
    }

    /**
     * Update an existing sender
     */
    public function updateSenderAction()
    {
        $id = $this->Request()->getParam('id');
        $data = $this->Request()->getParams();

        if ($id === null) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_id_passed', 'No ID passed'),
            ]);

            return;
        }

        $model = $this->get('models')->find(Sender::class, $id);
        if ($model === null) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_sender', 'Sender not found'),
            ]);

            return;
        }

        $model->fromArray($data);
        $this->get('models')->persist($model);
        $this->get('models')->flush();

        $this->View()->assign(['success' => true]);
    }

    /**
     * Get a list of all mail addresses
     */
    public function listRecipientsAction()
    {
        $filter = $this->Request()->getParam('filter');
        $sort = EntityAccess::removeSecretConditions(Address::class, $this->Request()->getParam('sort'));
        $limit = $this->Request()->getParam('limit', 10);
        $offset = $this->Request()->getParam('start', 0);

        $query = $this->getCampaignsRepository()->getListAddressesQuery($filter, $sort, $limit, $offset);
        $query->setHydrationMode(AbstractQuery::HYDRATE_ARRAY);

        $paginator = $this->getModelManager()->createPaginator($query);
        // Returns the total count of the query
        $totalResult = $paginator->count();
        // Returns the customer data
        $result = EntityAccess::removeSecretFields(Address::class, iterator_to_array($paginator));

        $this->View()->assign([
            'success' => true,
            'data' => $result,
            'total' => $totalResult,
        ]);
    }

    /**
     * Get a list of existing senders
     */
    public function listSenderAction()
    {
        $filter = $this->Request()->getParam('filter');
        $sort = $this->Request()->getParam('sort');
        $limit = $this->Request()->getParam('limit', 10);
        $offset = $this->Request()->getParam('start', 0);

        $query = $this->getCampaignsRepository()->getListSenderQuery($filter, $sort, $limit, $offset);

        $query->setHydrationMode(AbstractQuery::HYDRATE_ARRAY);
        $paginator = $this->getModelManager()->createPaginator($query);
        // Returns the total count of the query
        $totalResult = $paginator->count();
        // Returns the customer data
        $result = iterator_to_array($paginator);

        $this->View()->assign([
            'success' => true,
            'data' => $result,
            'total' => $totalResult,
        ]);
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Get all newsletters with status -1 that nobody uses any more
     */
    public function getPreviewNewslettersQuery()
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $builder = $this->get('models')->createQueryBuilder();

        $builder->select([
            'mailing',
            'container',
            'text',
        ]);
        $builder->from(Newsletter::class, 'mailing')
            ->leftJoin('mailing.containers', 'container')
            ->leftJoin('container.text', 'text')
            ->where('mailing.status = -1')
            // nuevo5: the newest ones may belong to a preview another user has open; the date has no time
            ->andWhere('mailing.date < :date OR mailing.date IS NULL')
            ->setParameter('date', date('Y-m-d', strtotime('-1 day')));

        return $builder->getQuery();
    }

    /**
     * Get a list of existing newslettes
     */
    public function listNewslettersAction()
    {
        $filter = $this->Request()->getParam('filter');
        $sort = $this->Request()->getParam('sort', [['property' => 'mailing.date', 'direction' => 'DESC'], ['property' => 'mailing.id', 'direction' => 'DESC']]);
        $limit = $this->Request()->getParam('limit', 10);
        $offset = $this->Request()->getParam('start', 0);

        // Delete old previews
        $results = $this->getPreviewNewslettersQuery()->getResult();
        foreach ($results as $model) {
            $this->get('models')->remove($model);
        }
        $this->get('models')->flush();

        // Get the revenue for the newsletters
        $sql = "SELECT
                partnerID, ROUND(SUM((o.invoice_amount_net-o.invoice_shipping_net)/currencyFactor),2) AS `revenue`
            FROM
                `s_order` as o
            WHERE
                o.status != 4
            AND
                o.status != -1
            AND
                o.partnerID <> ''
            GROUP BY o.partnerID";
        $revenues = Shopware()->Db()->fetchAssoc($sql);

        // Get newsletters
        /** @var Query<array<string, mixed>> $query */
        $query = $this->getCampaignsRepository()->getListNewslettersQuery($filter, $sort, $limit, $offset);

        $query->setHydrationMode(AbstractQuery::HYDRATE_ARRAY);
        $paginator = $this->getModelManager()->createPaginator($query);

        // Returns the total count of the query
        $totalResult = $paginator->count();

        // Returns the customer data
        $result = iterator_to_array($paginator);

        // Get address count via plain sql in order to improve the speed
        $ids = [];
        foreach ($result as $newsletter) {
            $ids[] = $newsletter['id'];
        }
        $ids = implode(', ', $ids);

        $addresses = [];
        if ($ids !== '') {
            $sql = "SELECT lastmailing, COUNT(lastmailing) as addressCount
            FROM `s_campaigns_mailaddresses`
            WHERE lastmailing
            IN ( $ids )
            GROUP BY lastmailing";
            $addresses = Shopware()->Db()->fetchAssoc($sql);
        }

        $halted = $this->get(NewsletterRuns::class)->halted(array_map(intval(...), array_column($result, 'id')));

        // Join newsletters and corrsponding revenues
        foreach ($result as $key => $value) {
            // The editor shows the first container: the text, also if articles or a voucher stand above it
            usort($result[$key]['containers'], static fn (array $one, array $other): int => [$one['type'] !== Container::TYPE_TEXT, $one['position'], $one['id']] <=> [$other['type'] !== Container::TYPE_TEXT, $other['position'], $other['id']]);

            // Groups are stored serialized in the database.
            // Here they will be unserialized and flattened in order to match the ExJS RecipientGroup store
            $result[$key]['groups'] = $this->unserializeGroup($result[$key]['groups']);

            if (!isset($addresses[$value['id']])) {
                $result[$key]['addresses'] = 0;
            } else {
                $result[$key]['addresses'] = (int) $addresses[$value['id']]['addressCount'];
            }
            // An address counts for its latest newsletter only, the deliveries keep every one
            $deliveries = $this->get(NewsletterDeliveries::class)->counts((int) $value['id']);
            $result[$key]['addresses'] = max($result[$key]['addresses'], $deliveries[NewsletterDeliveries::SENT] ?? 0);

            $result[$key]['problem'] = match ((int) $value['status'] === 1 ? $halted[(int) $value['id']] ?? null : null) {
                NewsletterVouchers::NO_CODES => $this->translateMessage('state/halted_voucher_codes', 'Halted: the voucher has no free codes left. Create more codes under Vouchers. The cron address then goes on by itself. Without it, cancel the sending and release the newsletter again.'),
                NewsletterVouchers::INVALID => $this->translateMessage('state/halted_voucher_invalid', 'Halted: the voucher is not valid at the moment. Check its period, its shop and whether it has individual codes. The cron address then goes on by itself. Without it, cancel the sending and release the newsletter again.'),
                default => '',
            };

            $revenue = $revenues['sCampaign' . $value['id']]['revenue'];
            if ($revenue !== null) {
                $result[$key]['revenue'] = $revenue;
            }
        }

        $this->View()->assign([
            'success' => true,
            'data' => $result,
            'total' => $totalResult,
        ]);
    }

    /**
     * Will be executed if the user activates / deactivates a newsletter in the grid via the action column
     */
    public function releaseNewsletterAction()
    {
        $active = $this->Request()->getParam('status');
        $id = (int) $this->Request()->getParam('id');

        if ($id === 0) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_id_passed', 'No ID passed'),
            ]);

            return;
        }

        $modelManager = $this->get(ModelManager::class);
        $model = $modelManager->find(Newsletter::class, $id);

        if ($model instanceof Shopware\Models\Newsletter\Newsletter) {
            $model->setStatus($active);
        } else {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('error_msg/no_newsletter_belongs_to_id', 'No Newsletter belongs to the passed ID'), ]);

            return;
        }

        $error = $this->saveNewsletter($model);
        if ($error !== null) {
            $this->View()->assign(['success' => false, 'message' => $error]);

            return;
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * Method to define acl dependencies in backend controllers
     * <code>
     * $this->addAclPermission("name_of_action_with_action_prefix","name_of_assigned_privilege","optionally error message");
     * // $this->addAclPermission("indexAction","read","Ops. You have no permission to view that...");
     * </code>
     */
    protected function initAcl()
    {
        // Read
        $this->addAclPermission('getNewsletterGroups', 'read', 'Insufficient Permissions');
        $this->addAclPermission('listRecipients', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getPreviewNewsletters', 'read', 'Insufficient Permissions');
        $this->addAclPermission('listNewsletters', 'read', 'Insufficient Permissions');

        // Write
        $this->addAclPermission('updateRecipient', 'write', 'Insufficient Permissions');
        $this->addAclPermission('createNewsletter', 'write', 'Insufficient Permissions');
        $this->addAclPermission('createSender', 'write', 'Insufficient Permissions');
        $this->addAclPermission('updateSender', 'write', 'Insufficient Permissions');

        // Delete
        $this->addAclPermission('deleteNewsletter', 'delete', 'Insufficient Permissions');
        $this->addAclPermission('deleteRecipientGroup', 'delete', 'Insufficient Permissions');
        $this->addAclPermission('deleteRecipient', 'delete', 'Insufficient Permissions');
        $this->addAclPermission('deleteSender', 'delete', 'Insufficient Permissions');
        $this->addAclPermissions('read', ['getGroups', 'listSender']);
        $this->addAclPermissions('write', ['createRecipient', 'updateNewsletter', 'createNewsletterGroup', 'releaseNewsletter']);
    }

    /**
     * Saves nothing if the newsletter is released and nobody would get it, because sending would end at once, or if
     * nobody knows any more who has it already, or if its voucher has not enough codes.
     *
     * @return string|null message, null if the newsletter was saved
     */
    private function saveNewsletter(Newsletter $newsletter): ?string
    {
        $models = $this->get(ModelManager::class);
        $connection = $this->get(Connection::class);
        $connection->beginTransaction();
        try {
            $models->persist($newsletter);
            $models->flush();
            $error = $this->updateRecipientCount((int) $newsletter->getId());
            if ($error === null) {
                if ((int) $newsletter->getStatus() === 1) {
                    $this->get(NewsletterRuns::class)->resume((int) $newsletter->getId());
                }
                $connection->commit();

                return null;
            }
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
        $connection->rollBack();
        $models->clear();

        return $error;
    }

    /**
     * @return string|null message, null if the newsletter can be sent or is not released
     */
    private function updateRecipientCount(int $id): ?string
    {
        $connection = $this->get(Connection::class);
        $row = $connection->fetchAssociative('SELECT * FROM s_campaigns_mailings WHERE id = ? AND status IN (0, 1)', [$id]);
        if ($row === false) {
            return null;
        }
        if ((int) $row['status'] === 1 && $this->get(NewsletterDeliveries::class)->summedAt($id) !== null) {
            return $this->translateMessage('error_msg/deliveries_summed', 'The delivery data of this newsletter has been replaced by sums. It cannot be sent again. Duplicate it instead.');
        }
        $confirmedOnly = $this->isConfirmedOnly($id);
        $count = $this->get(NewsletterRecipients::class)->count(NewsletterRecipients::decode($row['groups']), (int) $row['languageID'], $confirmedOnly);

        // Plugins may add recipients of their own to this method
        if ((int) $row['status'] === 1 && $count['total'] === 0 && !$this->get('shopware_controllers_backend_newsletter')->getMailingEmails($id, 1)) {
            return $count['excluded'] > 0
                ? $this->translateMessage('error_msg/no_confirmed_recipients', 'None of the selected addresses has confirmed the subscription by email')
                : $this->translateMessage('error_msg/no_newsletter_recipients', 'The newsletter has no recipients');
        }
        $error = (int) $row['status'] === 1 ? $this->getVoucherError($row, $count['total']) : null;
        if ($error !== null) {
            return $error;
        }
        if ($confirmedOnly) {
            $connection->update('s_campaigns_mailings', ['recipients' => $count['total']], ['id' => $id]);
        }

        return null;
    }

    /**
     * The editor does not show the voucher, but the mails need its codes.
     *
     * @param array<string, mixed> $row
     */
    private function getVoucherError(array $row, int $recipients): ?string
    {
        $fields = $this->get(NewsletterDetails::class)->fields($row);
        $voucherId = NewsletterElements::voucherId($fields['elements']);
        if (empty($voucherId)) {
            return null;
        }
        $open = $recipients - array_sum($this->get(NewsletterDeliveries::class)->counts((int) $row['id']));

        return match ($this->get(NewsletterVouchers::class)->problem($voucherId, $fields['shopId'], $fields['scheduledAt'], $open)) {
            NewsletterVouchers::NO_CODES => $this->translateMessage('error_msg/voucher_codes', 'The voucher of the newsletter has fewer free codes than there are recipients. Create more codes under Vouchers.'),
            NewsletterVouchers::INVALID => $this->translateMessage('error_msg/voucher_invalid', 'The voucher of the newsletter is not valid when it is sent. Check its period, its shop and whether it has individual codes.'),
            default => null,
        };
    }

    private function isConfirmedOnly(int $id): bool
    {
        return (bool) $this->get(Connection::class)->fetchOne('SELECT ' . NewsletterRecipients::CONFIRMED_ONLY . ' FROM s_campaigns_mailings WHERE id = ?', [$id]);
    }

    /**
     * @return string|null message, null if the recipient can be saved
     */
    private function getRecipientError(string $email, int $groupId, int $id = 0, bool $checkAddress = true, bool $checkGroup = true): ?string
    {
        if ($checkAddress && !MailTemplateInput::isAddress($email)) {
            return $this->translateMessage('error_msg/invalid_address', 'The email address is not valid');
        }
        $connection = $this->get(Connection::class);
        if ($checkGroup && $connection->fetchOne('SELECT 1 FROM s_campaigns_groups WHERE id = ?', [$groupId]) === false) {
            return $this->translateMessage('error_msg/no_group', 'Recipient group not found');
        }
        if ($connection->fetchOne('SELECT 1 FROM s_campaigns_mailaddresses WHERE email = ? AND groupID = ? AND id <> ? LIMIT 1', [$email, $groupId, $id]) !== false) {
            return $this->translateMessage('error_msg/recipient_exists', 'The email address is already in this group');
        }

        return null;
    }

    /**
     * Little helper function, that puts the array in the form found in the database originally and serializes it
     *
     * @param array $groups
     *
     * @return string
     */
    private function serializeGroup($groups)
    {
        $newGroup = [[], [], []];

        foreach ($groups as $key => $values) {
            if ($values['isCustomerGroup'] === true) {
                $newGroup[0][$values['groupkey']][] = $values['number'];
            } elseif ($values['streamId'] !== null) {
                $newGroup[2][$values['streamId']][] = $values['number'];
            } else {
                $newGroup[1][$values['internalId']][] = $values['number'];
            }
        }

        return serialize($newGroup);
    }

    /**
     * Helper function which takes a serializes group string from the database and puts it in a flattened form
     *
     * @param string $group
     *
     * @return array
     */
    private function unserializeGroup($group)
    {
        $groups = unserialize($group, ['allowed_classes' => false]);

        $flattenedGroup = [];
        foreach ($groups as $group => $item) {
            foreach ($item as $id => $number) {
                switch ($group) {
                    case 0:
                        $flattenedGroup[] = [
                            'internalId' => null,
                            'number' => $number,
                            'name' => '',
                            'streamId' => null,
                            'groupkey' => $id,
                            'isCustomerGroup' => true,
                        ];
                        break;
                    case 1:
                        $flattenedGroup[] = [
                            'internalId' => $id,
                            'number' => $number,
                            'name' => '',
                            'streamId' => null,
                            'groupkey' => false,
                            'isCustomerGroup' => false,
                        ];
                        break;
                    case 2:
                        $flattenedGroup[] = [
                            'internalId' => null,
                            'number' => $number,
                            'name' => '',
                            'streamId' => $id,
                            'groupkey' => false,
                            'isCustomerGroup' => false,
                        ];
                        break;
                }
            }
        }

        return $flattenedGroup;
    }

    /**
     * Helper function to get the correct translation
     *
     * @param string $name
     * @param string $default
     *
     * @return string
     */
    private function translateMessage($name, $default = null)
    {
        $namespace = Shopware()->Snippets()->getNamespace('backend/newsletter_manager/main');

        return $namespace->get($name, $default);
    }
}
