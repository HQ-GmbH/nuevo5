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

namespace Shopware\Components\Captcha;

use Enlight_Controller_Request_Request;
use Enlight_Template_Manager;
use Shopware\Components\Random;
use Shopware_Components_Config;
use Symfony\Component\DependencyInjection\ContainerInterface;

class LegacyCaptcha extends AbstractCaptcha
{
    public const SESSION_KEY = __CLASS__ . '_solutions';
    public const CAPTCHA_METHOD = 'legacy';

    /**
     * Captchas a session can have open at the same time, e.g. in several tabs
     */
    private const MAX_OPEN = 51;

    /**
     * Wrong answers per image, afterwards a new one is needed
     */
    private const MAX_ATTEMPTS = 5;

    private const ATTEMPTS_KEY = __CLASS__ . '_attempts';

    private const LENGTH = 5;

    private ContainerInterface $container;

    /**
     * The container is optional, as plugins may create the captcha with the two arguments it had before.
     */
    public function __construct(
        Shopware_Components_Config $config,
        Enlight_Template_Manager $templateManager,
        ?ContainerInterface $container = null
    ) {
        $this->container = $container ?? Shopware()->Container();
        parent::__construct($config, $templateManager);
    }

    /**
     * {@inheritdoc}
     */
    public function validate(Enlight_Controller_Request_Request $request)
    {
        if (!empty($this->config->get('CaptchaColor'))) {
            $captcha = $request->get('sCaptcha');
            $rand = $request->get('sRand');
            $session = $this->container->get('session');
            $solutions = $session->get(self::SESSION_KEY, []);
            if (!\is_string($captcha) || !\is_string($rand) || !isset($solutions[$rand])) {
                return false;
            }
            $answer = str_replace(' ', '', strtolower($captcha));
            if (!hash_equals($solutions[$rand], $answer)) {
                // An empty field is no attempt
                if ($answer !== '') {
                    $this->countWrongAnswer($rand, $solutions);
                }

                return false;
            }

            // Each captcha can be used once
            unset($solutions[$rand]);
            $session->set(self::SESSION_KEY, $solutions);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function getTemplateData()
    {
        $rand = Random::getAlphanumericString(32);

        $string = Random::getString(self::LENGTH, '0123456789abcdef');

        $imgResource = $this->getImageResource($string);

        ob_start();
        imagepng($imgResource, null, 9);
        $img = (string) ob_get_clean();
        unset($imgResource);
        $img = base64_encode($img);

        // The form only knows the name of the captcha ("sRand"), the solution stays in the session
        $session = $this->container->get('session');
        $solutions = \array_slice($session->get(self::SESSION_KEY, []), 1 - self::MAX_OPEN, null, true);
        $solutions[$rand] = $string;
        $session->set(self::SESSION_KEY, $solutions);

        return [
            'img' => $img,
            'sRand' => $rand,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getName()
    {
        return self::CAPTCHA_METHOD;
    }

    /**
     * @param array<string, string> $solutions
     */
    private function countWrongAnswer(string $rand, array $solutions): void
    {
        $session = $this->container->get('session');
        // Counters of captchas that are used or replaced are not needed any more
        $attempts = array_intersect_key($session->get(self::ATTEMPTS_KEY, []), $solutions);
        $attempts[$rand] = ($attempts[$rand] ?? 0) + 1;
        if ($attempts[$rand] >= self::MAX_ATTEMPTS) {
            unset($solutions[$rand], $attempts[$rand]);
            $session->set(self::SESSION_KEY, $solutions);
        }
        $session->set(self::ATTEMPTS_KEY, $attempts);
    }
}
