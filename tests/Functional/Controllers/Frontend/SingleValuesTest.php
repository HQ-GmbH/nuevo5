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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Enlight_Components_Test_Controller_TestCase;
use Enlight_Controller_Request_RequestHttp as Request;
use Nuevo5\Components\Http\SingleValues;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

/**
 * Public forms answer to a list as to an empty field.
 */
class SingleValuesTest extends Enlight_Components_Test_Controller_TestCase
{
    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $query
     */
    #[DataProvider('forms')]
    public function testListsAreNoError(string $url, array $post, array $query = []): void
    {
        $this->Request()->setMethod($post === [] ? 'GET' : 'POST');
        $this->Request()->setPost($post);
        $this->Request()->setQuery($query);
        $this->dispatch($url);

        static::assertLessThan(500, $this->Response()->getHttpResponseCode());
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, mixed>, 2?: array<string, mixed>}>
     */
    public static function forms(): iterable
    {
        $list = ['x'];
        yield 'registration' => ['register/saveRegister', ['register' => 'x']];
        yield 'registration parts' => ['register/saveRegister', ['register' => ['personal' => $list, 'billing' => 'x']]];
        yield 'registration fields' => ['register/saveRegister', ['register' => ['personal' => ['email' => $list, 'password' => $list, 'accountmode' => $list, 'sValidation' => $list], 'billing' => ['country' => $list]]]];
        yield 'password of the registration' => ['register/ajaxValidatePassword', ['register' => ['personal' => ['password' => $list, 'accountmode' => $list]]]];
        yield 'group of the registration' => ['register', [], ['sValidation' => $list]];
        yield 'forgotten password' => ['account/password', ['email' => $list]];
        yield 'newsletter' => ['newsletter', ['newsletter' => $list, 'subscribeToNewsletter' => '1', 'firstname' => $list, 'lastname' => $list]];
        yield 'contact form' => ['forms/index/sFid/5', ['Submit' => '1', 'vorname' => $list, 'email' => $list, 'kommentar' => $list]];
        yield 'contact form without post' => ['forms/index/sFid/5', [], ['Submit' => '1', 'sInquiry' => 'detail', 'sOrdernumber' => $list]];
        yield 'review' => ['detail/rating/sArticle/3', ['sVoteName' => $list, 'sVoteMail' => $list, 'sVoteSummary' => $list, 'sVoteComment' => $list, 'sVoteStars' => $list]];
        yield 'product' => ['detail/index/sArticle/3', [], ['number' => $list, 'group' => 'x']];
        yield 'search' => ['search', [], ['sSearch' => $list, 's' => $list, 'f' => $list, 'sSupplier' => $list, 'p' => $list]];
        $filters = ['s' => $list, 'f' => $list, 'var' => $list, 'cf' => $list, 'rating' => $list, 'sSupplier' => $list, 'sFilterProperties' => $list, 'variants' => $list, 'categoryFilter' => $list];
        yield 'listing' => ['listing/index/sCategory/14', [], $filters];
        yield 'category' => ['cat', [], $filters + ['sCategory' => '14']];
        yield 'readable address of a category' => ['Genusswelten/Edelbraende/', [], $filters];
        yield 'number of products' => ['widgets/listing/listingCount', [], $filters + ['sCategory' => '14']];
        yield 'basket' => ['checkout/addArticle', ['sAdd' => $list, 'sQuantity' => $list, 'sTargetAction' => $list]];
        yield 'accessories' => ['checkout/addArticle', ['sAdd' => 'SW10178', 'sAddAccessories' => 'SW10178;SW10179', 'sAddAccessoriesQuantity' => '1;2']];
        yield 'captcha' => ['widgets/captcha/getCaptchaByName', [], ['captchaName' => $list]];
        yield 'voucher' => ['checkout/addVoucher', ['sVoucher' => $list]];
        yield 'page' => ['', [], ['sViewport' => $list, 'sAction' => $list, 'module' => $list, 'sLanguage' => $list, 'themeHash' => $list]];
    }

    /**
     * @param string|list<string> $email
     * @param string|list<string> $password
     */
    #[DataProvider('logins')]
    public function testLoginAnswersAsToAWrongPassword($email, $password): void
    {
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['email' => $email, 'password' => $password]);
        $this->dispatch('account/login');

        static::assertSame(200, $this->Response()->getHttpResponseCode());
        static::assertSame(
            [Shopware()->Snippets()->getNamespace('frontend/account/internalMessages')->get('LoginFailure')],
            $this->View()->getAssign('sErrorMessages')
        );
        static::assertEmpty(Shopware()->Session()->get('sUserId'));
    }

    /**
     * @return iterable<string, array{string|list<string>, string|list<string>}>
     */
    public static function logins(): iterable
    {
        yield 'wrong password' => ['test@example.com', 'wrong'];
        yield 'list of passwords' => ['test@example.com', ['nuevo5demo']];
        yield 'list of addresses' => [['test@example.com'], 'nuevo5demo'];
        yield 'unknown address' => ['nobody@example.com', ['nuevo5demo']];
    }

    public function testKeepsListsThatAPageExpects(): void
    {
        $request = new Request();
        $request->setControllerName('account');
        $request->setActionName('saveEmail');
        $request->setPost(['email' => ['email' => 'a@example.com'], 'sTarget' => ['x'], 'own' => ['x']]);
        $values = new SingleValues();
        $values->apply($request);
        static::assertSame(['email' => ['email' => 'a@example.com'], 'own' => ['x']], $request->getPost());

        $request->setActionName('login');
        $values->apply($request);
        static::assertSame(['own' => ['x']], $request->getPost());
        $request->setPost([]);
    }

    public function testOtherNamesOfAPage(): void
    {
        $values = new SingleValues();
        foreach (['cat' => 'rating', 'login' => 'password', 'searchFuzzy' => 'f', 'support' => 'sInquiry'] as $controller => $field) {
            $request = new Request();
            $request->setControllerName($controller);
            $request->setPost([$field => ['x'], 'own' => ['x']]);
            $values->apply($request);
            static::assertSame(['own' => ['x']], $request->getPost(), $controller);
            $request->setPost([]);
        }
    }

    public function testCookies(): void
    {
        $request = new SymfonyRequest([], [], [], ['shop' => ['x'], 'currency' => '1', 'other' => ['x']]);
        SingleValues::cleanCookies($request);
        static::assertSame(['currency' => '1', 'other' => ['x']], $request->cookies->all());
    }
}
