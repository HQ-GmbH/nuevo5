<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\Components;

use Shopware\Components\Model\ModelManager;
use HQGmbHEnterpriseSearch\Models\Settings;

/**
 * Description of SettingProvider
 *
 * @author christopher
 */
class SettingProvider implements SettingProviderInterface{

    /**
     *
     * @var ModelManager
     */
    private $mm;

    public function __construct(ModelManager $mm) {
        $this->mm = $mm;
    }

    /**
     * 
     * @return Settings
     */
    public function getSetting() {
        try {
            $repo = Shopware()->Container()->get('models')->getRepository(\Shopware\Models\Shop\Shop::class);
            $shop = $repo->getActiveById(1);
            $settings = $this->mm->getRepository(Settings::class)->findOneBy(['shopId' => $shop->getId()]);
            if ($settings != null) {
                return $settings;
            }
        } catch (\Exception $ex) {
            Shopware()->Container()->get('pluginlogger')->error($ex->getMessage(), $ex->getTrace());
        }
        return new Settings();
    }

}
