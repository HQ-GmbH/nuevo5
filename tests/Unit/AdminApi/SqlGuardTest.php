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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Shipping\SqlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What own SQL of shipping methods, product exports and basket columns may contain. ShippingTest runs the usual conditions
 * in the database.
 */
class SqlGuardTest extends TestCase
{
    #[DataProvider('usual')]
    public function testUsualConditionsAreAllowed(string $sql): void
    {
        static::assertNull(SqlGuard::check($sql));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function usual(): iterable
    {
        foreach ([
            'b.weight > 1 AND b.amount * 2 < 100.5',
            "us.zipcode LIKE '18%' OR us.zipcode BETWEEN '25980' AND '25999'",
            "us.street NOT REGEXP 'pack(station|stelle)' AND LOWER(us.city) != 'helgoland'",
            "u.customergroup IN ('EK', 'H') AND u.accountmode = 0",
            'b.userID IN (SELECT id FROM s_user WHERE email LIKE "%@example.com")',
            'EXISTS (SELECT 1 FROM s_order o WHERE o.userID = u.id AND o.status >= 0)',
            'EXISTS(SELECT * FROM s_user WHERE id = b.userID AND active = 1)',
            'EXISTS (SELECT o.* FROM s_order o JOIN s_user x ON x.id = o.userID WHERE x.id = u.id)',
            '(SELECT COUNT(*) FROM s_user WHERE id = b.userID) * 2 = 2',
            'EXISTS (SELECT * FROM s_order WHERE userID = b.userID AND status = 2)',
            'NOT EXISTS (SELECT * FROM s_order_notes n WHERE n.userID = b.userID)',
            '(SELECT COUNT(*) FROM s_order_notes WHERE userID = b.userID) > 1',
            'NOT EXISTS (SELECT * FROM s_order_basket ob JOIN s_articles_attributes a ON a.articledetailsID = ob.articleID WHERE ob.sessionID = b.sessionID AND a.attr1 = 1)',
            "b.sessionID NOT IN (SELECT DISTINCT sessionID FROM s_order_basket WHERE ordernumber = 'SW10001')",
            '(SELECT MAX(`ob`.`quantity`) FROM `s_order_basket` `ob` WHERE `ob`.`sessionID`=`b`.`sessionID` GROUP BY `ob`.`sessionID`) < 5',
            '(SELECT COUNT(*) FROM s_order WHERE userID = b.userID) = 0 /* first order * only */',
            "b.countryID = 2 AND (HOUR(NOW()) < 14 OR WEEKDAY(NOW()) IN (5, 6)) AND us.city != 'password'",
            "us.company = 'Müller & Söhne; GmbH' OR us.company = 'It''s' OR us.company = \"union\"",
            'b.weight > 0.5and b.amount > 1.',
            '(SELECT SUM(c) FROM (SELECT 1 AS c UNION ALL SELECT 2) x) = 3',
        ] as $sql) {
            yield $sql => [$sql];
        }
    }

    #[DataProvider('refused')]
    public function testRefuses(string $sql, string $code, ?string $term): void
    {
        static::assertSame(['code' => $code, 'term' => $term], SqlGuard::check($sql));
    }

    /**
     * @return iterable<array{string, string, string|null}>
     */
    public static function refused(): iterable
    {
        foreach ([
            // Comments and hints
            ["1 --\t", '--'],
            ['1 --', '--'],
            ['1 /*!80000 , 2 */', '/*'],
            ['1 /*M! , 2 */', '/*'],
            ['(SELECT /*+ MAX_EXECUTION_TIME(0) */ 1)', '/*'],
            // Several statements, variables, placeholders
            ['1; SELECT 1', ';'],
            ['@a := 1', '@'],
            ['b.userID = ?', '?'],
            ["1\0", null],
            // Writing and files
            ["(SELECT 1 INTO DUMPFILE 'x')", 'INTO'],
            ["(SELECT 1.5INTO OUTFILE 'x')", 'INTO'],
            ["(SELECT 1 `a`INTO OUTFILE 'x')", 'INTO'],
            ["(SELECT 'a'INTO OUTFILE 'x')", 'INTO'],
            ["LOAD_FILE('x') IS NULL", 'LOAD_FILE'],
            ['(SELECT id FROM s_order LIMIT 1 FOR SHARE) > 0', 'FOR SHARE'],
            ['(SELECT id FROM s_order LIMIT 1 LOCK IN SHARE MODE) > 0', 'LOCK IN'],
            ['NEXT VALUE FOR s_n5 > 0', 'NEXT VALUE'],
            ['NEXTVAL(s_n5) > 0', 'NEXTVAL'],
            // Time
            ['sleep/**/(1)', 'sleep'],
            ['BENCHMARK (1, 1)', 'BENCHMARK'],
            ["IS_FREE_LOCK('x')", 'IS_FREE_LOCK'],
            // Passwords, keys and sessions
            ['LENGTH(u.password) > 1', 'password'],
            ['u.`password` IS NULL', 'password'],
            ['(SELECT `s_user`.`login_token` FROM `s_user` LIMIT 1) = 1', 'login_token'],
            ["u.log\u{130}n_to\u{212A}en = 1", 'login_token'],
            ["u.pa\u{17F}\u{17F}word = 1", 'password'],
            ['u.confirmationkey = 1', 'confirmationkey'],
            ['EXISTS (SELECT 1 FROM `shop`.`s_nuevo5_secret`)', 's_nuevo5_secret'],
            ['EXISTS (SELECT 1 FROM S_NUEVO5_WEBHOOK)', 'S_NUEVO5_WEBHOOK'],
            ['EXISTS (SELECT 1 FROM s_core_optin)', 's_core_optin'],
            ['EXISTS (SELECT 1 FROM(s_core_config_values))', 's_core_config_values'],
            ['EXISTS (SELECT 1 FROM s_mail_log)', 's_mail_log'],
            ['EXISTS (SELECT 1 FROM s_core_payment_data)', 's_core_payment_data'],
            ['EXISTS (SELECT 1 FROM information_schema.tables)', 'information_schema'],
            ['(SELECT 1 UNION SELECT apiKey FROM s_order) = 1', 'apiKey'],
            ['b.sessionID LIKE "a%"', 'sessionID'],
            ['(SELECT MAX(u2.`sessionID`) FROM s_user u2) = 1', 'sessionID'],
            ["(SELECT MAX(o.temporaryID) FROM s_order o) = '1'", 'temporaryID'],
            ['(SELECT 1 FROM s_order o WHERE o.`TEMPORARYID` = 1) = 1', 'TEMPORARYID'],
            ['(SELECT MAX(sUniqueID) FROM s_order_notes) IS NULL', 'sUniqueID'],
            ['EXISTS (SELECT 1 FROM s_order_basket_signatures)', 's_order_basket_signatures'],
            // All columns of a table that has such a column
            ['(SELECT COUNT(*) FROM (SELECT o.* FROM s_order o) y) > 0', '*'],
            ['(SELECT COUNT(*) FROM (SELECT * FROM s_order_notes) y) > 0', '*'],
            ['(1, 2) = (SELECT * FROM s_user LIMIT 1)', '*'],
            ['(SELECT COUNT(*) FROM (SELECT x.* FROM s_user x) y) > 0', '*'],
            ['(SELECT COUNT(*) FROM (SELECT `1`.* FROM s_user `1`) y) > 0', '*'],
            ['(SELECT COUNT(*) FROM (SELECT 1, 2 UNION SELECT*FROM s_user) y) > 0', '*'],
            ['EXISTS (SELECT * FROM (SELECT * FROM s_user) y WHERE y.id = 1)', '*'],
            ['EXISTS (SELECT * FROM s_user UNION SELECT 1)', '*'],
            ['(SELECT COUNT(*) FROM (TABLE s_user) y) > 0', 'TABLE'],
            ['u.*', '*'],
            ['MAX(a.id) as n5, *', '*'],
        ] as [$sql, $term]) {
            yield addcslashes($sql, "\0..\x1F") => [$sql, 'not_allowed', $term];
        }
        yield 'text that is not UTF-8' => ["us.city = '\xC3'", 'not_allowed', null];
        yield 'open quote after an escaped one' => ["us.city = 'a\\'", 'quotes', "'"];
        yield 'open name' => ['`a', 'quotes', '`'];
        yield 'only a comment' => ['/* a */', 'syntax', null];
    }
}
