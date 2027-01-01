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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Newsletter\NewsletterRuns;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Mail\MailTemplateEngine;
use Nuevo5\Components\Newsletter\NewsletterDeliveries;
use Nuevo5\Components\Newsletter\NewsletterRecipients;
use Nuevo5\Components\Newsletter\NewsletterSender;
use Nuevo5\Components\Newsletter\NewsletterTracking;
use Nuevo5\Components\Newsletter\NewsletterUnsubscribeLinks;
use Nuevo5\Components\Newsletter\NewsletterViewSignature;
use Nuevo5\Components\Newsletter\NewsletterVoucherException;
use Nuevo5\Components\Newsletter\NewsletterVouchers;
use Shopware\Bundle\MailBundle\Service\Filter\NewsletterMailFilter;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\CSRFWhitelistAware;
use Shopware\Components\Model\Exception\ModelNotFoundException;
use Shopware\Components\Routing\RouterInterface;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Components\Validator\EmailValidator;
use Shopware\Models\Newsletter\Container;
use Shopware\Models\Plugin\Plugin;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Response;

class Shopware_Controllers_Backend_Newsletter extends Enlight_Controller_Action implements CSRFWhitelistAware
{
    /**
     * Init controller method
     *
     * Disables the authorization-checking and template renderer.
     */
    public function init()
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Front()->Plugins()->ViewRenderer()->setNoRender();
    }

    /**
     * {@inheritdoc}
     */
    public function getWhitelistedCSRFActions()
    {
        return [
            'view',
            'index',
            'cron',
            'log',
        ];
    }

    /**
     * Index action method
     *
     * Forwards the request to the proper action.
     */
    public function indexAction()
    {
        if ($this->Request()->getParam('id')) {
            if ($this->Request()->getParam('testmail')) {
                return $this->forward('mail');
            }

            return $this->forward('view');
        } elseif ($this->Request()->getParam('campaign')) {
            return $this->forward('view');
        }

        return $this->forward('cron');
    }

    /**
     * View action method
     *
     * Shows a complete preview of the newsletter.
     */
    public function viewAction()
    {
        $hash = null;

        if ($this->Request()->getParam('id')) {
            $mailingID = (int) $this->Request()->getParam('id');
            if (!$this->mayNewsletters('read')) {
                $hash = $this->createHash($mailingID);
                if (!$this->isHash($hash)) {
                    return;
                }
            }
        } else {
            $mailingID = (int) $this->Request()->getParam('campaign');
            $mailaddressID = (int) $this->Request()->getParam('mailaddress');
            $hash = $this->createHash($mailaddressID, $mailingID);
            if (!$this->isHash($hash)) {
                return;
            }
        }

        $mailing = $this->initMailing($mailingID);
        if (!\is_array($mailing)) {
            return;
        }

        $template = $this->initTemplate($mailing);

        if (!empty($mailaddressID)) {
            $sql = 'SELECT email FROM s_campaigns_mailaddresses WHERE id=?';
            $email = Shopware()->Db()->fetchOne($sql, [$mailaddressID]);
            $user = $this->getMailingUserByEmail($email);
            $template->assign('sUser', $user, true);
            $template->assign('sCampaignHash', $hash, true);
            $template->assign('sRecommendations', $this->getMailingSuggest($mailing['id'], $user['userID']), true);

            // Only whoever has the link of the mail gets it here, too
            $links = $this->get(NewsletterUnsubscribeLinks::class);
            $reference = $this->Request()->getParam(NewsletterUnsubscribeLinks::PARAMETER);
            if ($links->resolve(NewsletterUnsubscribeLinks::FORM, $reference) !== null) {
                $template->assign('sUnsubscribeReference', $reference, true);
                $template->assign('sUnsubscribeLink', $links->formUrl($this->get(RouterInterface::class), $reference), true);
            }
            $this->Response()->headers->set('Cache-Control', 'no-store, private');
            $this->Response()->headers->set('Referrer-Policy', 'same-origin');
            $this->Response()->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        $body = $template->fetch('newsletter/index/' . $mailing['template'], $template);

        if (!$this->Request()->getParam('id')) {
            $body = $this->trackFilter($body, $mailing['id']);
        }

        if (empty($mailing['plaintext'])) {
            $body = $template->fetch('newsletter/index/' . $mailing['template'], $template);
        } else {
            $body = $template->fetch('newsletter/alt/' . $mailing['template'], $template);
        }

        if (empty($mailing['plaintext'])) {
            // The preview of the backend must not count as opened
            $body = $this->Request()->getParam('id') ? NewsletterTracking::withoutPixel((string) $body) : $this->trackFilter($body, $mailing['id']);
        } else {
            $this->Response()->headers->set('content-type', 'text/plain');
            $body = $this->altFilter($body);
        }

        echo $body;
    }

    /**
     * Mail action method
     *
     * Sends one or more newsletter emails.
     */
    public function mailAction()
    {
        $mailingID = (int) $this->Request()->getParam('id');

        // Default cron operation - will automatically get a newsletter which needs to be send
        if (empty($mailingID)) {
            $this->sendNextBatch();

            return;
        }

        if (!$this->mayNewsletters('write')) {
            return;
        }

        $mailing = $this->initMailing($mailingID);
        if (!\is_array($mailing)) {
            return;
        }

        $template = $this->initTemplate($mailing);
        $user = $this->getMailingUserByEmail($this->Request()->getParam('testmail'));

        /** @var Enlight_Components_Mail $mail */
        $mail = clone Shopware()->Container()->get('mail');
        $mail->setFrom(
            $template->fetch('string:' . $mailing['sendermail'], $template),
            $template->fetch('string:' . $mailing['sendername'], $template)
        );
        // The template has an example code; codes of the voucher are for the recipients
        $this->fillMail($mail, $template, $mailing, $user, false);
        $mail->clearRecipients();
        $mail->addTo($user['email']);
        $mail->setAssociation(NewsletterMailFilter::NEWSLETTER_MAIL, true);

        $counter = 0;
        if (!$this->container->get(EmailValidator::class)->isValid($user['email'])) {
            echo "Skipped invalid email\n";
        } else {
            try {
                $mail->send();
                ++$counter;
            } catch (Exception $e) {
                echo $e->getMessage() . "\n";
            }
        }
        echo $counter . ' out of 1 Mails sent successfully';
    }

    /**
     * Puts the newsletter with the data of one recipient into the mail.
     *
     * @param Enlight_Template_Manager $template     template of {@see initTemplate()}
     * @param array<string, mixed>     $mailing
     * @param array<string, mixed>     $user         data of {@see getMailingUserByEmail()}
     * @param bool                     $drawVouchers whether the recipient gets a code of the voucher
     *
     * @throws NewsletterVoucherException if there is no code for the recipient
     */
    public function fillMail(Enlight_Components_Mail $mail, $template, array $mailing, array $user, bool $drawVouchers = true): void
    {
        $template->assign('sUser', $user, true);
        $hash = $this->createHash((int) $user['mailaddressID'], (int) $mailing['id']);
        $template->assign('sCampaignHash', $hash, true);
        $template->assign('sRecommendations', $this->getMailingSuggest($mailing['id'], $user['userID']), true);

        $voucher = $drawVouchers ? $this->drawVoucher($template, (int) $mailing['languageID']) : null;
        if ($voucher !== null) {
            $template->assign('sVoucher', $voucher, true);
        }

        try {
            if (empty($mailing['plaintext'])) {
                $body = $template->fetch('newsletter/index/' . $mailing['template'], $template);
                if (!empty($body)) {
                    $mail->setBodyHtml($this->trackFilter($body, $mailing['id']));
                }
            }
            $bodyText = $template->fetch('newsletter/alt/' . $mailing['template'], $template);
            if (!empty($bodyText)) {
                $mail->setBodyText($this->altFilter($bodyText));
            }

            $mail->clearSubject();
            $mail->setSubject($template->fetch('string:' . $mailing['subject'], $template));
        } catch (Throwable $exception) {
            if ($voucher !== null) {
                $this->get(NewsletterVouchers::class)->giveBack((int) $voucher['id'], $voucher['code']);
            }
            throw $exception;
        }
    }

    /**
     * Cron action method
     *
     * Sends the newsletter emails as a cronjob.
     */
    public function cronAction()
    {
        /** @var Shopware_Plugins_Core_Cron_Bootstrap|null $cronBootstrap */
        $cronBootstrap = $this->getPluginBootstrap('Cron');
        if ($cronBootstrap && !$cronBootstrap->authorizeCronAction($this->Request())) {
            $this->Response()
                ->clearHeaders()
                ->setStatusCode(Response::HTTP_FORBIDDEN)
                ->appendBody('Forbidden');

            return;
        }

        $this->Response()->headers->set('content-type', 'text/plain');
        $this->mailAction();
    }

    /**
     * Log action method
     *
     * Logs read the email newsletter.
     */
    public function logAction()
    {
        $mailing = (int) $this->Request()->getParam('mailing');
        $mail = (int) $this->Request()->getParam('mailaddress');

        if (empty($mailing) || empty($mail) || !$this->get(NewsletterTracking::class)->isEnabled()) {
            return;
        }

        $sql = 'SELECT email FROM s_campaigns_mailaddresses WHERE id=?';
        $email = Shopware()->Db()->fetchOne($sql, [$mail]);

        if (empty($email)) {
            return;
        }

        $sql = '
            UPDATE s_campaigns_mailaddresses
            SET lastread=lastmailing
            WHERE lastmailing=?
            AND email=?
        ';
        $stm = Shopware()->Db()->query($sql, [$mailing, $email]);

        if ($stm->rowCount()) {
            $sql = 'UPDATE s_campaigns_mailings SET `read`=`read`+1 WHERE id=?';
            Shopware()->Db()->query($sql, [$mailing]);
        }

        $this->Response()->headers->set('content-type', 'image/gif');
        $image = imagecreate(1, 1);
        if ($image === false) {
            return;
        }
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        imagefill($image, 1, 1, $white);
        imagegif($image);
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Init mailing method
     *
     * Initializes the mailing using the mailing id.
     *
     * @param int|null $mailingID
     *
     * @return array|null
     */
    public function initMailing($mailingID = null)
    {
        $mailing = $this->getMailing($mailingID);
        if (empty($mailing)) {
            return null;
        }
        $repository = $this->get('models')->getRepository(Shop::class);
        $shop = $repository->getActiveById($mailing['languageID']);
        if ($shop === null) {
            throw new ModelNotFoundException(Shop::class, $mailing['languageID']);
        }

        $this->Request()
            ->setHttpHost((string) $shop->getHost())
            ->setBasePath($shop->getBasePath())
            ->setBaseUrl($shop->getBasePath());

        $this->get(ShopRegistrationServiceInterface::class)->registerShop($shop);

        Shopware()->Session()->set('sUserGroup', $mailing['customergroup']);
        $sql = 'SELECT * FROM s_core_customergroups WHERE groupkey=?';
        Shopware()->Session()->set('sUserGroupData', Shopware()->Db()->fetchRow($sql, [$mailing['customergroup']]));

        Shopware()->Container()->get(RouterInterface::class)->setGlobalParam('module', 'frontend');
        Shopware()->Config()->offsetSet('DontAttachSession', true);
        Shopware()->Container()->get(ContextServiceInterface::class)->initializeShopContext();

        return $mailing;
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Init template method
     *
     * Initializes the template using the mailing data.
     *
     * @param array $mailing
     *
     * @return Enlight_Template_Manager
     */
    public function initTemplate($mailing)
    {
        // Texts and theme files of the newsletter run with the rules for mails, as in the preview
        $template = MailTemplateEngine::create(Shopware()->Template());
        $shop = Shopware()->Shop();
        $inheritance = Shopware()->Container()->get('theme_inheritance');

        $config = $inheritance->buildConfig(
            $shop->getTemplate(),
            $shop,
            false
        );

        $user = $this->getMailingUserByEmail(Shopware()->Config()->get('Mail'));
        $template->assign('sUser', $user, true);
        $hash = $this->createHash((int) $user['mailaddressID'], (int) $mailing['id']);
        $template->assign('sCampaignHash', $hash, true);
        $template->assign('sRecommendations', $this->getMailingSuggest($mailing['id'], $user['id']), true);
        $template->assign('sVoucher', $this->getMailingVoucher($mailing['id']), true);
        $template->assign('sCampaign', $this->getMailingDetails($mailing['id']), true);
        $template->assign('sConfig', MailTemplateEngine::settings(Shopware()->Config(), $template));
        $template->assign('sBasefile', Shopware()->Config()->get('BaseFile'));
        $template->assign('theme', $config);

        $templatePath = 'newsletter/index/' . $mailing['template'];

        if (!empty($mailing['plaintext'])) {
            $templatePath = 'newsletter/alt/' . $mailing['template'];
        }

        if (!$template->isCached($templatePath)) {
            $template->assign('sMailing', $mailing);
            $template->assign('sStart', ($shop->getSecure() ? 'https://' : 'http://') . $shop->getHost() . $shop->getBaseUrl());
            $template->assign('sUserGroup', Shopware()->System()->sUSERGROUP);
            $template->assign('sUserGroupData', Shopware()->System()->sUSERGROUPDATA);
            $template->assign('sMainCategories', Shopware()->Modules()->Categories()->sGetMainCategories());
        }

        return $template;
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Returns mailing data using the mailing id.
     *
     * @param int $id
     *
     * @return array
     */
    public function getMailing($id = null)
    {
        if (!empty($id)) {
            $where = Shopware()->Db()->quoteInto('cm.id=?', $id);
        } else {
            $where = 'cm.status=1 ';
        }
        // Those that wait for codes of their voucher come last and in turn, so that they do not hold up the others
        $sql = 'SELECT cm.*, ct.path as template
        FROM s_campaigns_mailings cm
        INNER JOIN s_campaigns_templates ct ON ct.id=cm.templateID
        LEFT JOIN ' . NewsletterRuns::TABLE . " halted ON halted.newsletter_id=cm.id AND halted.status='" . NewsletterRuns::SENDING . "'
            AND halted.background_error IN ('" . NewsletterVouchers::INVALID . "', '" . NewsletterVouchers::NO_CODES . "')
        WHERE " . $where . '
        AND (`timed_delivery` <= ?
        OR `timed_delivery` IS NULL)
        ORDER BY halted.id IS NOT NULL, IF(halted.id IS NULL, NULL, cm.locked), cm.id';

        // The time of PHP, as in the term: the clock of the database may have another time zone
        return Shopware()->Db()->fetchRow($sql, [date('Y-m-d H:i:s')]);
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Returns mailing details by mailing id.
     *
     * @param int $id
     *
     * @return array
     */
    public function getMailingDetails($id)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $details = Shopware()->Modules()->Marketing()->sMailCampaignsGetDetail((int) $id);
        if (!\is_array($details)) {
            return [];
        }

        foreach ($details['containers'] as $key => $container) {
            if ($container['type'] === Container::TYPE_VOUCHER) {
                if (!empty($container['value'])) {
                    $details['voucher'] = $container['value'];
                }
                $details['containers'][$key]['type'] = Container::TYPE_TEXT;
            }
            if ($container['type'] === Container::TYPE_SUGGEST) {
                $details['suggest'] = true;
            }
        }
        $details['containers'] = $this->visibleContainers($details['containers']);

        return $details;
    }

    /**
     * Without contents that would only leave an empty box in the mail: articles that are no longer sold, and a text nobody
     * wrote beside other contents.
     *
     * @param array<array<string, mixed>> $containers
     *
     * @return list<array<string, mixed>>
     */
    public function visibleContainers(array $containers): array
    {
        $isEmpty = static function (array $container): bool {
            $data = $container['data'] ?? [];

            return match ($container['type'] ?? '') {
                Container::TYPE_PRODUCTS => $data === [],
                Container::TYPE_TEXT => \is_array($data) && trim(($data['headline'] ?? '') . ($data['html'] ?? '') . ($data['image'] ?? '')) === '',
                default => false,
            };
        };

        return \count($containers) < 2 ? array_values($containers) : array_values(array_filter($containers, static fn (array $container): bool => !$isEmpty($container)));
    }

    /**
     * Returns the article suggests based on the customer.
     *
     * @param int $id
     * @param int $userID
     *
     * @return array
     */
    public function getMailingSuggest($id, $userID)
    {
        return [];
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Returns mailing voucher using the voucher id.
     *
     * @param int $id
     *
     * @return array|bool
     */
    public function getMailingVoucher($id)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $sql = 'SELECT c.value, m.timed_delivery FROM s_campaigns_containers c LEFT JOIN s_campaigns_mailings m ON m.id=c.promotionID WHERE c.type=? AND c.promotionID=? ORDER BY c.id LIMIT 1';
        $voucher = Shopware()->Db()->fetchRow($sql, [Container::TYPE_VOUCHER, $id]);
        if (empty($voucher['value'])) {
            return false;
        }

        return $this->findVoucher((int) $voucher['value'], $voucher['timed_delivery']);
    }

    /**
     * Voucher with an example code, false if it is not valid on the day of sending or has no individual codes.
     *
     * @param string|null $scheduledAt term of the newsletter
     *
     * @return array<string, mixed>|false
     */
    public function findVoucher(int $voucherId, ?string $scheduledAt = null): array|false
    {
        $day = NewsletterVouchers::day($scheduledAt);
        $sql = "
            SELECT ev.*, 'VOUCHER123' as code
            FROM s_emarketing_vouchers ev
            WHERE  ev.modus = 1 AND (ev.valid_to >= ? OR ev.valid_to IS NULL)
            AND (ev.valid_from <= ? OR ev.valid_from IS NULL)
            AND ev.id=?
        ";

        return Shopware()->Db()->fetchRow($sql, [$day, $day, $voucherId]) ?: false;
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Returns the mailing email addresses based on the mailing id.
     *
     * @param int      $id
     * @param int|null $limit null for the basic setting "MailCampaignsPerCall"
     *
     * @return array|false
     */
    public function getMailingEmails($id, $limit = null)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $sql = 'SELECT `groups`, languageID, ' . NewsletterRecipients::CONFIRMED_ONLY . ' FROM s_campaigns_mailings WHERE id=?';
        $mailing = Shopware()->Db()->fetchRow($sql, [$id]);

        if (empty($mailing)) {
            return false;
        }

        if ($limit === null) {
            $limit = !empty(Shopware()->Config()->get('MailCampaignsPerCall')) ? (int) Shopware()->Config()->get('MailCampaignsPerCall') : 1000;
        }

        return Shopware()->Container()->get(NewsletterRecipients::class)->open((int) $id, NewsletterRecipients::decode($mailing['groups']), (int) $mailing['languageID'], $limit, (bool) $mailing[NewsletterRecipients::CONFIRMED_ONLY]);
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Returns a new voucher code using the voucher id.
     *
     * @param int $voucherID
     *
     * @return string|false
     */
    public function getVoucherCode($voucherID)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        return Shopware()->Container()->get(NewsletterVouchers::class)->draw((int) $voucherID) ?? false;
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Returns mailing user data by email.
     *
     * @param string $email
     *
     * @return array
     */
    public function getMailingUserByEmail($email)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $select = '
            cm.email, cm.email as newsletter, cg.name as `group`,
            IFNULL(u.salutation, nd.salutation) as salutation,
            IFNULL(u.title, nd.title) as title,
            IFNULL(u.firstname, nd.firstname) as firstname,
            IFNULL(u.lastname, nd.lastname) as lastname,
            IFNULL(ub.street, nd.street) as street,
            IFNULL(ub.zipcode, nd.zipcode) as zipcode,
            IFNULL(ub.city, nd.city) as city,
            customer,
            lastmailing,
            lastread,
            cm.id as mailaddressID,
            u.id as userID
        ';

        $sql = '
            SELECT ' . $select . '
            FROM s_campaigns_mailaddresses cm
            LEFT JOIN s_campaigns_groups cg
            ON cg.id=cm.groupID
            LEFT JOIN s_campaigns_maildata nd
            ON nd.email=cm.email
            LEFT JOIN s_user u
            ON u.email=cm.email
            AND u.accountmode=0
            LEFT JOIN s_user_addresses ub
            ON u.default_billing_address_id=ub.id
            AND u.id = ub.user_id
            WHERE cm.email=?
            ORDER BY (nd.groupID = cm.groupID) DESC, cm.id, nd.id, u.id
            LIMIT 1
        ';
        // The group and the personal data have to belong together, see the ordering
        $user = Shopware()->Db()->fetchRow($sql, [$email]);

        if (empty($user)) {
            // Not a recipient, e.g. the address of a test mail
            $user = array_fill_keys([
                'group', 'salutation', 'title', 'firstname', 'lastname', 'street', 'zipcode', 'city',
                'customer', 'lastmailing', 'lastread', 'mailaddressID', 'userID',
            ], null);
            $user['email'] = $user['newsletter'] = $email;
        }

        return $user;
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Pre filter the old template source.
     *
     * @param string $source
     *
     * @return string
     */
    public function preFilter($source)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $source = str_replace('<suggestions></suggestions>', '{include file="suggest`$sMailing.template`"}', $source);
        $source = str_replace('<weblog></weblog>', '<img src="{url module=backend controller=newsletter action=log mailing=$sMailing.id mailaddress=$sUser.mailaddressID fullPath}" style="width:1px;height:1px">', $source);
        $source = str_replace('@suggestions', '{include file="alt/suggest`$sMailing.template`"}', $source);
        $source = str_replace('http://intranet.shopware2.de/magneto/templates/0/de/media/', '../../media/', $source);
        $source = preg_replace('#{eval var=($sCampaignContainer.data.link)}#Umsi', '{include file="string:`$1`"}', $source);

        return $source;
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Replaces the relative pictures links with absolute links.
     *
     * @param string $source
     *
     * @return string
     */
    public function outputFilter($source)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $source = preg_replace('#(src|background)="([^:"./][^:"]+)"#Umsi', '$1="../../campaigns/$2"', $source);
        $callback = [Shopware()->Plugins()->Core()->PostFilter(), 'rewriteSrc'];

        return preg_replace_callback('#<(link|img|script|input|a|form|iframe|td)[^<>]*(href|src|action|background)="([^"]*)".*>#Umsi', $callback, $source);
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Removes the unneeded metadata in the alternative view.
     *
     * @param string $source
     *
     * @return string
     */
    public function altFilter($source)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $source = preg_replace('#<a.+href="(.*)".*>#Umsi', '$1', $source);
        $source = str_replace(['<br />', '</p>', '&nbsp;'], ["\n", "\n", ' '], $source);
        $source = trim(strip_tags((string) preg_replace('/<(head|title|style|script)[^>]*>.*?<\/\\1>/s', '', $source)));

        return html_entity_decode($source);
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Adds a parameter to the internal tracking urls.
     *
     * @param string $source
     * @param int    $mailingID
     *
     * @return string
     */
    public function trackFilter($source, $mailingID)
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        if (!Shopware()->Container()->get(NewsletterTracking::class)->isEnabled()) {
            return NewsletterTracking::withoutPixel((string) $source);
        }

        $track = 'sPartner=sCampaign' . (int) $mailingID;
        $host = preg_quote(Shopware()->Config()->get('BasePath'), '#');
        $pattern = '#href="(https?://' . $host . '[^<]*[?][^<]+)"#Umsi';
        $source = preg_replace($pattern, 'href="$1&' . $track . '"', $source);
        $pattern = '#href="(https?://' . $host . '[^?<]*)"#Umsi';

        return preg_replace($pattern, 'href="$1?' . $track . '"', $source);
    }

    /**
     * @deprecated in 5.6, will be private in 5.8
     *
     * Creates a hash based on the passed data, signed with a secret of the installation.
     *
     * @return string
     */
    public function createHash()
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be private with 5.8.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        return (new NewsletterViewSignature($this->get('dbal_connection')))->sign(\func_get_args());
    }

    /**
     * Voucher with a code of its own for the next recipient, null if the newsletter needs none.
     *
     * @param Enlight_Template_Manager $template
     *
     * @throws NewsletterVoucherException
     *
     * @return array<string, mixed>|null
     */
    private function drawVoucher($template, int $shopId): ?array
    {
        $voucher = $template->getTemplateVars('sVoucher');
        if (empty($voucher['id'])) {
            // Chosen, but not valid any more; a plugin may give a code without a voucher
            if (empty($voucher['code']) && !empty($template->getTemplateVars('sCampaign')['voucher'])) {
                throw new NewsletterVoucherException(NewsletterVouchers::INVALID);
            }

            return null;
        }
        // Again for every recipient: a batch may last beyond midnight, and somebody may change the voucher
        if (!$this->get(NewsletterVouchers::class)->isValid((int) $voucher['id'], $shopId, NewsletterVouchers::day(null))) {
            throw new NewsletterVoucherException(NewsletterVouchers::INVALID);
        }
        $code = (string) $this->getVoucherCode($voucher['id']);
        if ($code === '') {
            throw new NewsletterVoucherException(NewsletterVouchers::NO_CODES);
        }

        return ['code' => $code] + $voucher;
    }

    private function isHash(string $expected): bool
    {
        $hash = $this->Request()->getParam('hash');

        return \is_string($hash) && hash_equals($expected, $hash);
    }

    /**
     * Sends the next batch of the released newsletter that is due. The background worker may send the same newsletter:
     * both take the lock, and every address is claimed before its mail is sent (NewsletterDeliveries).
     */
    private function sendNextBatch(): void
    {
        $connection = Shopware()->Container()->get(Connection::class);
        if (!ShopLock::acquire($connection, NewsletterDeliveries::LOCK)) {
            echo "Lock condition detected ...\n";

            return;
        }

        try {
            $mailing = $this->initMailing();
            if (empty($mailing)) {
                echo "Nothing to do...\n";

                return;
            }
            echo "Current mail: '" . $mailing['subject'] . "'\n";

            // Short break between two calls; an aborted call no longer blocks the next ones, the lock ends with it
            if (!empty($mailing['locked']) && strtotime($mailing['locked']) > time() - 30) {
                echo 'Wait ' . (strtotime($mailing['locked']) + 30 - time()) . " seconds ...\n";

                return;
            }

            $sender = Shopware()->Container()->get(NewsletterSender::class);
            $emails = $this->getMailingEmails($mailing['id']) ?: [];
            $result = null;
            if ($emails !== []) {
                echo \count($emails) . " Recipients fetched\n";
                $result = $sender->send($this, $mailing, array_values($emails));
                foreach ($result['messages'] as $message) {
                    echo $message . "\n";
                }
                echo $result['sent'] . ' out of ' . \count($emails) . ' Mails sent successfully';
            }

            // Also if a plugin names only addresses that have the newsletter already
            if ($result === null || ($result['claimed'] === 0 && $result['complete'])) {
                echo $sender->complete((int) $mailing['id']) ? "Mailing completed\n" : "No recipients, the release was taken back\n";

                return;
            }
            if ($result['refused'] || $result['halted'] !== null) {
                // The sender has set the break
                return;
            }

            Shopware()->Db()->query(
                'UPDATE s_campaigns_mailings SET locked=? WHERE id=?',
                [date('Y-m-d H:i:s', time() + 15), $mailing['id']]
            );
        } finally {
            ShopLock::release($connection, NewsletterDeliveries::LOCK);
        }
    }

    private function mayNewsletters(string $privilege): bool
    {
        $auth = Shopware()->Container()->get('auth');
        if (!$auth->hasIdentity()) {
            return false;
        }
        $identity = $auth->getIdentity();

        return Shopware()->Container()->get('acl')->isAllowed($identity->role ?? null, 'newslettermanager', $privilege);
    }

    /**
     * Returns plugin bootstrap if plugin exits, is enabled, and active.
     * Otherwise return null.
     *
     * @param string $pluginName
     *
     * @return Enlight_Plugin_Bootstrap|null
     */
    private function getPluginBootstrap($pluginName)
    {
        /** @var Shopware_Components_Plugin_Namespace $namespace */
        $namespace = Shopware()->Plugins()->Core();
        $pluginBootstrap = $namespace->get($pluginName);

        if (!$pluginBootstrap instanceof Enlight_Plugin_Bootstrap) {
            return null;
        }

        /** @var Plugin|null $plugin */
        $plugin = $this->get('models')->find(Plugin::class, $pluginBootstrap->getId());
        if (!$plugin) {
            return null;
        }

        if (!$plugin->getActive() || !$plugin->getInstalled()) {
            return null;
        }

        return $pluginBootstrap;
    }
}
