<?php

declare(strict_types=1);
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
use Doctrine\DBAL\Exception as DbalException;
use Nuevo5\Components\Blog\ProductBlogArticles;
use Nuevo5\Components\Form\ConfirmationLinks;
use Nuevo5\Components\HttpCache\PersonalAnswer;
use Nuevo5\Components\Review\ReviewDecision;
use Nuevo5\Components\Review\ReviewVerification;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Random;
use Shopware\Components\Validator\EmailValidator;
use Shopware\Models\Category\Category;
use Shopware_Components_Config as Config;

class Shopware_Controllers_Frontend_Detail extends Enlight_Controller_Action
{
    /**
     * Pre dispatch method
     *
     * Sets the scope
     */
    public function preDispatch()
    {
        $this->View()->setScope(Smarty::SCOPE_PARENT);
    }

    /**
     * Error action method for not found/inactive products
     * Can throw an exception that is handled by the default error controller
     * or show a custom page with related products
     *
     * @return void
     */
    public function errorAction()
    {
        $config = $this->container->get(Config::class);
        if (!$config->get('RelatedArticlesOnArticleNotFound')) {
            throw new Enlight_Controller_Exception('Product not found', 404);
        }

        $this->Response()->setStatusCode((int) $config->get('PageNotFoundCode', 404));
        $this->View()->assign('sRelatedArticles', $this->container->get('modules')->Marketing()->sGetSimilarArticles(
            (int) $this->Request()->getParam('sArticle'),
            (int) $config->get('maxcrosssimilar', 4)
        ));
    }

    /**
     * Index action method
     *
     * Read the product details and base rating form data
     * Loads on demand a custom template
     *
     * @return void
     */
    public function indexAction()
    {
        $id = (int) $this->Request()->getParam('sArticle');
        $tpl = (string) $this->Request()->getParam('template');

        if ($id <= 0) {
            $this->forward('error');

            return;
        }

        $view = $this->View();
        $view->assign('sAction', $view->getAssign('sAction') ?: 'index', true);
        $view->assign('sErrorFlag', $view->getAssign('sErrorFlag') ?: [], true);
        $view->assign('sFormData', $view->getAssign('sFormData') ?: [], true);
        $view->assign('userLoggedIn', (bool) $this->container->get('session')->get('sUserId'));

        if (!empty($this->container->get('session')->get('sUserId')) && empty($this->Request()->get('sVoteName'))
            && $this->Request()->getParam('__cache') !== null) {
            $userData = $this->container->get('modules')->Admin()->sGetUserData();
            if (\is_array($userData)) {
                PersonalAnswer::mark($this->Request());
                $view->assign('sFormData', [
                    'sVoteMail' => $userData['additional']['user']['email'],
                    'sVoteName' => $userData['billingaddress']['firstname'] . ' ' . $userData['billingaddress']['lastname'],
                ]);
            }
        }

        $number = $this->Request()->getParam('number');
        $selection = $this->Request()->getParam('group', []);
        $selection = \is_array($selection) ? $selection : [];

        $categoryId = (int) $this->Request()->get('sCategory');
        if (!$this->isValidCategory($categoryId)) {
            $categoryId = 0;
        }

        try {
            $product = $this->container->get('modules')->Articles()->sGetArticleById(
                $id,
                $categoryId,
                $number,
                $selection
            );
        } catch (Exception $e) {
            $product = null;
        }

        if (empty($product) || empty($product['articleName'])) {
            $this->forward('error');

            return;
        }

        $this->Request()->setQuery('sCategory', $product['categoryID']);

        $template = trim($product['template']);
        if (!empty($template)) {
            $view->loadTemplate('frontend/detail/' . $product['template']);
        } elseif (!empty($product['mode'])) {
            $view->loadTemplate('frontend/blog/detail.tpl');
        } elseif ($tpl === 'ajax') {
            $view->loadTemplate('frontend/detail/ajax.tpl');
        }

        $product = $this->container->get('modules')->Articles()->sGetConfiguratorImage($product);
        $product['sBundles'] = false;

        if (!empty($this->container->get(Config::class)->get('InquiryID'))) {
            $view->assign('sInquiry', $this->Front()->ensureRouter()->assemble([
                'sViewport' => 'support',
                'sFid' => $this->container->get(Config::class)->get('InquiryID'),
                'sInquiry' => 'detail',
                'sOrdernumber' => $product['ordernumber'],
            ]));
        }

        if (!empty($product['categoryID'])) {
            $breadcrumb = array_reverse($this->container->get('modules')->Categories()->sGetCategoriesByParent($product['categoryID']));
            $categoryInfo = end($breadcrumb);
        } else {
            $breadcrumb = [];
            $categoryInfo = null;
        }

        $view->assign('sBreadcrumb', $breadcrumb);
        $view->assign('sCategoryInfo', $categoryInfo);
        $view->assign('sArticle', $product);
        // nuevo5: blog articles about the product; the answer for another variant replaces only the part above them
        $blog = $tpl === 'ajax' ? ['articles' => [], 'categoryIds' => []] : $this->container->get(ProductBlogArticles::class)
            ->load((int) $product['articleID'], $this->container->get(ContextServiceInterface::class)->getShopContext());
        $view->assign('nuevo5BlogArticles', $blog['articles']);
        $view->assign('nuevo5BlogCategoryIds', $blog['categoryIds']);
        $view->assign('rand', Random::getAlphanumericString(32));
    }

    /**
     * product quick view method
     *
     * Fetches the correct product corresponding to the given order number.
     * Assigns the product information to the sArticle view variable.
     *
     * @return void
     */
    public function productQuickViewAction()
    {
        $orderNumber = (string) $this->Request()->get('ordernumber');

        if (empty($orderNumber)) {
            throw new Enlight_Controller_Exception('Argument ordernumber missing', 404);
        }

        $productService = $this->get('shopware_storefront.list_product_service');
        $context = $this->get('shopware_storefront.context_service')->getContext();

        $product = $productService->get($orderNumber, $context);
        if (!$product) {
            $productOrderNumber = $this->get('dbal_connection')->fetchOne(
                'SELECT ordernumber FROM s_addon_premiums WHERE ordernumber_export = :ordernumber',
                ['ordernumber' => $orderNumber]
            );
            if ($productOrderNumber) {
                $product = $productService->get($productOrderNumber, $context);
            }
        }
        if ($product) {
            $this->View()->assign('sArticle', $this->get('legacy_struct_converter')->convertListProductStruct($product));
        }
    }

    /**
     * Rating action method
     *
     * Save and review the product rating
     *
     * @return void
     */
    public function ratingAction()
    {
        $id = (int) $this->Request()->getParam('sArticle');
        if (empty($id)) {
            $this->forward('error');

            return;
        }

        $product = $this->container->get('modules')->Articles()->sGetArticleNameByArticleId($id);
        if (empty($product)) {
            $this->forward('error');

            return;
        }

        $voteConfirmed = false;

        // nuevo5 (R8b): who may write reviews and whether the review is a verified purchase; decided on the server
        // from the session (customer, token of the reminder mail), never from request parameters
        $verification = $this->container->get(ReviewVerification::class);
        $customerId = (int) $this->container->get('session')->get('sUserId');
        $decision = $verification->decide($id, $customerId > 0 ? $customerId : null, $this->getReviewToken($id));

        $hash = $this->Request()->getParam('sConfirmation');
        $links = $this->container->get(ConfirmationLinks::class);
        $confirmation = $links->find('swProductVote', $hash);
        if ($confirmation !== null) {
            $this->container->get('front')->ensureRequest()->setPost($confirmation['data']);
            $voteConfirmed = true;
        }

        if ($decision->error === ReviewDecision::ERROR_LOGIN) {
            $sErrorFlag['nuevo5ReviewLogin'] = true;
        } elseif ($decision->error === ReviewDecision::ERROR_PURCHASE) {
            $sErrorFlag['nuevo5ReviewPurchase'] = true;
        }

        if (empty($this->container->get('front')->ensureRequest()->getPost('sVoteSummary'))) {
            $sErrorFlag['sVoteSummary'] = true;
        }

        if (!$voteConfirmed) {
            $captchaValidator = $this->container->get('shopware.captcha.validator');

            if (!$captchaValidator->validate($this->Request())) {
                $sErrorFlag['sCaptcha'] = true;
            }
        }

        $validator = $this->container->get(EmailValidator::class);
        if (!empty($this->container->get(Config::class)->get('sOPTINVOTE'))
            && (empty($this->container->get('front')->ensureRequest()->getPost('sVoteMail'))
                || !$validator->isValid($this->container->get('front')->ensureRequest()->getPost('sVoteMail')))
        ) {
            $sErrorFlag['sVoteMail'] = true;
        }

        $view = $this->View();

        if (empty($sErrorFlag)) {
            // A token of the reminder mail already proves access to the order's email address: no double opt-in
            if (!empty($this->container->get(Config::class)->get('sOPTINVOTE'))
                && !$voteConfirmed && empty($this->container->get('session')->get('sUserId'))
                && $decision->token === null
            ) {
                $hash = $links->create('swProductVote', $this->container->get('front')->ensureRequest()->getPost());

                $link = $this->Front()->ensureRouter()->assemble([
                    'sViewport' => 'detail',
                    'action' => 'rating',
                    'sArticle' => $id,
                    'sConfirmation' => $hash,
                ]);

                $context = [
                    'sConfirmLink' => $link,
                    'sArticle' => ['articleName' => $product],
                ];

                $mail = $this->container->get('templatemail')->createMail('sOPTINVOTE', $context);
                $mail->addTo($this->Request()->getParam('sVoteMail'));
                $mail->send();
            } else {
                $this->container->get(Config::class)->offsetUnset('sOPTINVOTE');
                $save = function () use ($decision, $verification, $id): bool {
                    // one-time use: a token used in the meantime saves the review without verification
                    if ($decision->token !== null && !$verification->consumeToken($decision->token)) {
                        $decision = $decision->withoutVerification();
                    }
                    $this->container->get('modules')->Articles()->sSaveComment($id);
                    $inserts = $this->container->get('session')->get('sArticleCommentInserts');
                    if (isset($inserts[$id])) {
                        $verification->apply((int) $inserts[$id], $decision);
                    }

                    return true;
                };
                $previousVote = $this->container->get('session')->get('sArticleCommentInserts')[$id] ?? null;
                try {
                    $saved = $voteConfirmed
                        ? $links->redeem('swProductVote', $hash, $save)
                        : $this->container->get(Connection::class)->transactional($save);
                } catch (Throwable $exception) {
                    $this->restoreSavedVote($id, $previousVote);
                    throw $exception;
                }
                // Only now: if saving fails, the next attempt still needs it
                if ($saved && $decision->token !== null) {
                    $this->forgetReviewToken($id);
                    $verification->removeExpiredTokens();
                }
            }
        } else {
            $view->assign('sFormData', $this->container->get('front')->ensureRequest()->getPost());
            $view->assign('sErrorFlag', $sErrorFlag);
        }

        $view->assign('sAction', 'ratingAction');

        $this->forward(
            $this->Request()->getParam('sTargetAction', 'index'),
            $this->Request()->getParam('sTarget', 'detail')
        );
    }

    /**
     * nuevo5 (R8b): target of the link in the rating reminder mail. Stores a valid token in the session and
     * redirects to the reviews of the product; the token is not part of the product page, so that the cached page
     * stays the same for everybody. Redirects are not cached by the HTTP cache.
     *
     * @return void
     */
    public function reviewTokenAction()
    {
        $token = (string) $this->Request()->getParam('token');
        $purchase = $token === '' ? null : $this->container->get(ReviewVerification::class)->checkToken($token);
        if ($purchase === null) {
            $this->redirect(['controller' => 'index']);

            return;
        }

        $session = $this->container->get('session');
        $tokens = $session->get(ReviewVerification::SESSION_TOKENS);
        $tokens = \is_array($tokens) ? $tokens : [];
        $tokens[$purchase['articleId']] = $token;
        $session->set(ReviewVerification::SESSION_TOKENS, $tokens);

        $this->redirectToReviews($purchase['articleId']);
    }

    /**
     * nuevo5 (R8b): "please log in to write a review". Remembers the product and opens the login; after the login,
     * reviewReturn leads back to the reviews of the product.
     *
     * @return void
     */
    public function reviewLoginAction()
    {
        $id = (int) $this->Request()->getParam('sArticle');
        if ($id <= 0) {
            $this->redirect(['controller' => 'index']);

            return;
        }
        if (!empty($this->container->get('session')->get('sUserId'))) {
            $this->redirectToReviews($id);

            return;
        }

        $this->container->get('session')->set(ReviewVerification::SESSION_RETURN, $id);
        $this->redirect(['controller' => 'account', 'action' => 'login', 'sTarget' => 'detail', 'sTargetAction' => 'reviewReturn']);
    }

    /**
     * nuevo5 (R8b): return to the reviews of the product remembered by reviewLogin.
     *
     * @return void
     */
    public function reviewReturnAction()
    {
        $session = $this->container->get('session');
        $id = (int) $session->get(ReviewVerification::SESSION_RETURN);
        $session->offsetUnset(ReviewVerification::SESSION_RETURN);
        if ($id <= 0) {
            $this->redirect(['controller' => 'index']);

            return;
        }

        $this->redirectToReviews($id);
    }

    private function redirectToReviews(int $articleId): void
    {
        $this->redirect($this->Front()->ensureRouter()->assemble([
            'sViewport' => 'detail',
            'sArticle' => $articleId,
            'jumpTab' => 'rating',
        ]) . '#detail--product-reviews');
    }

    /**
     * Token of the reminder mail for the article, stored in the session by reviewToken.
     */
    private function getReviewToken(int $articleId): ?string
    {
        $tokens = $this->container->get('session')->get(ReviewVerification::SESSION_TOKENS);

        return \is_array($tokens) && isset($tokens[$articleId]) && \is_string($tokens[$articleId]) ? $tokens[$articleId] : null;
    }

    private function forgetReviewToken(int $articleId): void
    {
        $session = $this->container->get('session');
        $tokens = $session->get(ReviewVerification::SESSION_TOKENS);
        if (\is_array($tokens)) {
            unset($tokens[$articleId]);
            $session->set(ReviewVerification::SESSION_TOKENS, $tokens);
        }
    }

    /**
     * nuevo5: After a rollback the new review does not exist and the previous one of this visitor still does. With the
     * id of the new one the next attempt could delete a foreign review: the database may assign the id again. If only
     * something after the commit failed, e.g. a listener, the new review is saved and stays the one of this visitor.
     *
     * @param int|string|null $voteId
     */
    private function restoreSavedVote(int $articleId, $voteId): void
    {
        $session = $this->container->get('session');
        $votes = $session->get('sArticleCommentInserts');
        if ($votes === null || $this->isVoteSaved($votes[$articleId] ?? null)) {
            return;
        }
        if ($voteId === null) {
            unset($votes[$articleId]);
        } else {
            $votes[$articleId] = $voteId;
        }
        $session->set('sArticleCommentInserts', $votes);
    }

    /**
     * @param int|string|null $voteId
     */
    private function isVoteSaved($voteId): bool
    {
        try {
            return $voteId !== null
                && $this->container->get(Connection::class)->fetchOne('SELECT 1 FROM s_articles_vote WHERE id = ?', [$voteId]) !== false;
        } catch (DbalException $exception) {
            // Connection lost: the caller reports why the review could not be saved
            return false;
        }
    }

    /**
     * Checks if the provided $categoryId is in the current shop's category tree
     */
    private function isValidCategory(int $categoryId): bool
    {
        $category = $this->container->get('shop')->getCategory();
        if (!$category instanceof Category) {
            return false;
        }

        $defaultShopCategoryId = $category->getId();

        $categoryPath = $this->get('models')->getRepository(Category::class)->getPathById($categoryId);

        if (!$categoryPath) {
            return true;
        }

        if (!\array_key_exists($defaultShopCategoryId, $categoryPath)) {
            return false;
        }

        return true;
    }
}
