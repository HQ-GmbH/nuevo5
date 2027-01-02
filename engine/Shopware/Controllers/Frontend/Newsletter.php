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
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Form\ConfirmationLinks;
use Nuevo5\Components\Form\EvenDuration;
use Nuevo5\Components\Newsletter\NewsletterUnsubscribeLinks;
use Nuevo5\Components\Newsletter\NewsletterViewSignature;
use Nuevo5\Components\ResultLimit;
use Shopware\Components\Captcha\HoneypotCaptcha;

class Shopware_Controllers_Frontend_Newsletter extends Enlight_Controller_Action
{
    /**
     * Index action method
     */
    public function indexAction()
    {
        $this->View()->assign('voteConfirmed', $this->isConfirmed());
        $this->Request()->setParam('voteConfirmed', $this->View()->voteConfirmed);
        $this->View()->assign('sUserLoggedIn', Shopware()->Modules()->Admin()->sCheckUser());

        $this->front->setParam('voteConfirmed', $this->View()->voteConfirmed);
        $this->front->setParam('optinNow', (new \DateTime())->format('Y-m-d H:i:s'));

        if ($this->Request()->get('sUnsubscribe') !== null) {
            $this->View()->assign('sUnsubscribe', true);
        } else {
            $this->View()->assign('sUnsubscribe', false);
        }

        $this->View()->assign('_POST', Shopware()->System()->_POST->toArray());

        $request = $this->Request();
        if ($request->isPost() || $request->get('sUnsubscribe') !== null || $request->get('sNewsletter') !== null || $request->get('sConfirmation') !== null) {
            $this->protectAddress();
        }

        if (!isset(Shopware()->System()->_POST['newsletter'])) {
            $this->fillInAddress(NewsletterUnsubscribeLinks::FORM);

            return;
        }

        if (Shopware()->System()->_POST['subscribeToNewsletter'] != 1) {
            // Unsubscribe user
            $duration = new EvenDuration(0.5);
            $status = Shopware()->Modules()->Admin()->sNewsletterSubscription(Shopware()->System()->_POST['newsletter'], true);
            if (\in_array($status['code'], [4, 5], true)) {
                // nuevo5: the same answer whether or not the address was subscribed
                $status = [
                    'code' => 5,
                    'message' => (string) $this->container->get('snippets')->getNamespace('frontend/account/internalMessages')
                        ->get('NewsletterUnsubscribed', 'If the address was subscribed, it is now unsubscribed.'),
                ];
                $duration->wait();
            }
            $this->View()->assign('sStatus', $status);

            $session = $this->container->get('session');
            if ($session->offsetExists('sNewsletter')) {
                $session->offsetSet('sNewsletter', false);
            }

            return;
        }

        $config = $this->container->get(\Shopware_Components_Config::class);
        $noCaptchaAfterLogin = $config->get('noCaptchaAfterLogin');
        // redirect user if captcha is active and request is sent from the footer
        if (strtolower($config->get('newsletterCaptcha')) !== 'nocaptcha'
            && $this->Request()->getPost('redirect') !== null
            // The confirmed form keeps this field
            && !$this->View()->getAssign('voteConfirmed')
            && !$this->isCompleteFooterForm()
            && !($noCaptchaAfterLogin && Shopware()->Modules()->Admin()->sCheckUser())) {
            return;
        }

        $duration = new EvenDuration();
        if (empty($config->get('sOPTINNEWSLETTER')) || $this->View()->getAssign('voteConfirmed')) {
            $subscribe = static fn (): array => Shopware()->Modules()->Admin()->sNewsletterSubscription(Shopware()->System()->_POST['newsletter']);
            if ($this->View()->getAssign('voteConfirmed')) {
                $status = null;
                $this->container->get(ConfirmationLinks::class)->redeem('swNewsletter', $request->get('sConfirmation'), static function () use ($subscribe, &$status): bool {
                    $status = $subscribe();

                    return $status['code'] === 3;
                });
                // Without a status another request has just used the link and subscribed the address
                $status ??= [
                    'code' => 3,
                    'message' => $this->container->get('snippets')->getNamespace('frontend/account/internalMessages')
                        ->get('NewsletterSuccess', 'Thank you for receiving our newsletter'),
                    'isNewRegistration' => false,
                ];
            } else {
                $status = $subscribe();
            }
            $this->View()->assign('sStatus', $status);
            if ($this->View()->getAssign('sStatus')['code'] == 3 && $this->View()->getAssign('sStatus')['isNewRegistration']) {
                // Send mail to subscriber
                $this->sendMail(Shopware()->System()->_POST['newsletter'], 'sNEWSLETTERCONFIRMATION');
            }
        } else {
            $this->View()->assign('sStatus', Shopware()->Modules()->Admin()->sNewsletterSubscription(Shopware()->System()->_POST['newsletter']));

            if ($this->View()->getAssign('sStatus')['code'] == 3) {
                if ($this->View()->getAssign('sStatus')['isNewRegistration']) {
                    Shopware()->Modules()->Admin()->sNewsletterSubscription(Shopware()->System()->_POST['newsletter'], true);
                    $hash = $this->container->get(ConfirmationLinks::class)->create('swNewsletter', Shopware()->System()->_POST->toArray());

                    $link = $this->Front()->ensureRouter()->assemble(['sViewport' => 'newsletter', 'action' => 'index', 'sConfirmation' => $hash]);

                    $this->sendMail(Shopware()->System()->_POST['newsletter'], 'sOPTINNEWSLETTER', $link);
                }

                $this->View()->assign('sStatus', ['code' => 3, 'message' => Shopware()->Snippets()->getNamespace('frontend')->get('sMailConfirmation')]);
            }
        }
        if ($this->View()->getAssign('sStatus')['code'] == 3) {
            // nuevo5: an even duration
            $duration->wait();
        }
    }

    /**
     * The address in the header "List-Unsubscribe" of a newsletter, opened in the browser: shows the form and changes
     * nothing. The call of a mail program (POST) does not get here, see Nuevo5\Components\Newsletter\OneClickUnsubscribe.
     */
    public function unsubscribeAction(): void
    {
        $this->protectAddress();
        $this->View()->loadTemplate('frontend/newsletter/index.tpl');
        $this->View()->assign([
            'voteConfirmed' => false,
            'sUserLoggedIn' => Shopware()->Modules()->Admin()->sCheckUser(),
            'sUnsubscribe' => true,
        ]);
        $this->fillInAddress(NewsletterUnsubscribeLinks::ONE_CLICK);
    }

    /**
     * Listing action method
     */
    public function listingAction()
    {
        if (strpos($this->Request()->getPathInfo(), '/newsletterListing') === 0) {
            $this->redirect(['controller' => 'newsletter', 'action' => 'listing', 'module' => 'frontend'], ['code' => 301]);

            return;
        }

        $customergroups = $this->getCustomerGroups();
        $customergroups = Shopware()->Db()->quote($customergroups);
        $context = $this->container->get(\Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface::class)->getShopContext();

        $perPage = (int) Shopware()->Config()->get('contentPerPage', 12);
        $page = ResultLimit::page($this->Request()->getQuery('sPage', 1), $perPage);

        $sql = "
            SELECT SQL_CALC_FOUND_ROWS id, IF(datum IS NULL,'',datum) as `date`, subject as description, sendermail, sendername
            FROM `s_campaigns_mailings`
            WHERE `status`!=0
            AND plaintext=0
            AND `publish`!=0
            AND languageID=?
            AND customergroup IN ($customergroups)
            ORDER BY `id` DESC
        ";
        $sql = Shopware()->Db()->limit($sql, $perPage, $perPage * ($page - 1));
        $result = Shopware()->Db()->query($sql, [$context->getShop()->getId()]);

        // $count has to be set before calling Router::assemble() because it removes the FOUND_ROWS()
        $sql = 'SELECT FOUND_ROWS() as count_' . md5($sql);
        $count = (int) Shopware()->Db()->fetchOne($sql);
        if ($perPage !== 0) {
            $count = ceil($count / $perPage);
        } else {
            $count = 0;
        }

        $content = [];
        while ($row = $result->fetch()) {
            $row['link'] = $this->Front()->ensureRouter()->assemble(['action' => 'detail', 'sID' => $row['id'], 'p' => $page]);
            $content[] = $row;
        }

        $pages = [];
        for ($i = 1; $i <= $count; ++$i) {
            if ($i == $page) {
                $pages['numbers'][$i]['markup'] = true;
            } else {
                $pages['numbers'][$i]['markup'] = false;
            }
            $pages['numbers'][$i]['value'] = $i;
            $pages['numbers'][$i]['link'] = $this->Front()->ensureRouter()->assemble(['sViewport' => 'newsletter', 'action' => 'listing', 'p' => $i]);
        }

        $this->View()->assign('sPage', $page);
        $this->View()->assign('sNumberPages', $count);
        $this->View()->assign('sPages', $pages);
        $this->View()->assign('sContent', $content);
        $this->View()->assign('shortParameters', $this->container->get('query_alias_mapper')->getQueryAliases());
    }

    /**
     * Detail action method
     */
    public function detailAction()
    {
        $customergroups = $this->getCustomerGroups();
        $customergroups = Shopware()->Db()->quote($customergroups);
        $context = $this->container->get(\Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface::class)->getShopContext();

        $sql = "
            SELECT id, IF(datum='00-00-0000','',datum) as `date`, subject as description, sendermail, sendername
            FROM `s_campaigns_mailings`
            WHERE `status`!=0
            AND plaintext=0
            AND publish!=0
            AND languageID=?
            AND id=?
            AND customergroup IN ($customergroups)
        ";
        $content = Shopware()->Db()->fetchRow($sql, [$context->getShop()->getId(), $this->Request()->get('sID')]);
        if (!empty($content)) {
            $content['hash'] = (new NewsletterViewSignature($this->container->get(Connection::class)))->ofNewsletter((int) $content['id']);
            $content['link'] = $this->Front()->ensureRouter()->assemble(['module' => 'backend', 'controller' => 'newsletter', 'id' => $content['id'], 'hash' => $content['hash'], 'fullPath' => true]);
        }

        $this->View()->assign('sContentItem', $content);
        $this->View()->assign('sBackLink', $this->Front()->ensureRouter()->assemble(['action' => 'listing']) . '?p=' . (int) $this->Request()->getParam('p', 1));
    }

    /**
     * Send mail method
     *
     * @param string      $recipient
     * @param string      $template
     * @param bool|string $optin
     */
    protected function sendMail($recipient, $template, $optin = false)
    {
        $context = [];

        if (!empty($optin)) {
            $context['sConfirmLink'] = $optin;
        }

        foreach ($this->Request()->getPost() as $key => $value) {
            $context['sUser.' . $key] = $value;
            $context['sUser'][$key] = $value;
        }

        $context = Shopware()->Events()->filter('Shopware_Controllers_Frontend_Newsletter_sendMail_FilterVariables', $context, [
            'template' => $template,
            'recipient' => $recipient,
            'optin' => $optin,
        ]);

        $mail = Shopware()->TemplateMail()->createMail($template, $context);
        $mail->addTo($recipient);
        $mail->send();
    }

    /**
     * Returns whether or not the current request contains
     * a valid newsletter confirmation
     *
     * @return bool
     */
    protected function isConfirmed()
    {
        $confirmation = $this->container->get(ConfirmationLinks::class)->find('swNewsletter', $this->Request()->get('sConfirmation'));
        if ($confirmation === null) {
            return false;
        }

        // Needed for 'added' date
        $this->front->setParam('optinDate', $confirmation['datum']);

        Shopware()->System()->_POST = $confirmation['data'];

        return true;
    }

    /**
     * Returns customer groups
     *
     * @return array
     */
    protected function getCustomerGroups()
    {
        $customergroups = ['EK'];

        $defaultCustomerGroupKey = Shopware()->Shop()->getCustomerGroup()->getKey();
        if (!empty($defaultCustomerGroupKey)) {
            $customergroups[] = $defaultCustomerGroupKey;
        }
        if (!empty(Shopware()->System()->sUSERGROUPDATA['groupkey'])) {
            $customergroups[] = Shopware()->System()->sUSERGROUPDATA['groupkey'];
        }
        $customergroups = array_unique($customergroups);

        return $customergroups;
    }

    /**
     * The form in the footer has the invisible field and, if the shop asks for it, the accepted privacy statement. A
     * theme with its own form may lack them; the visitor then completes the newsletter page as before.
     */
    private function isCompleteFooterForm(): bool
    {
        $config = $this->container->get(Shopware_Components_Config::class);
        $request = $this->Request();

        return strtolower((string) $config->get('newsletterCaptcha')) === HoneypotCaptcha::CAPTCHA_METHOD
            && $request->getPost('first_name_confirmation') !== null
            && (!$config->get('ACTDPRCHECK') || $request->getPost('privacy-checkbox') !== null);
    }

    /**
     * Fills in the address of the recipient whose link was opened. An invalid link shows the empty form.
     *
     * @param NewsletterUnsubscribeLinks::FORM|NewsletterUnsubscribeLinks::ONE_CLICK $purpose
     */
    private function fillInAddress(string $purpose): void
    {
        $reference = $this->Request()->get(NewsletterUnsubscribeLinks::PARAMETER);
        $this->View()->assign('sUnsubscribeEmail', $this->container->get(NewsletterUnsubscribeLinks::class)->resolve($purpose, $reference));
    }

    /**
     * The page may show an address, or its link leads to one: neither caches nor search engines nor other sites get it.
     */
    private function protectAddress(): void
    {
        $headers = $this->Response()->headers;
        $headers->set('Cache-Control', 'no-store, private');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('X-Robots-Tag', 'noindex, nofollow');
    }
}
