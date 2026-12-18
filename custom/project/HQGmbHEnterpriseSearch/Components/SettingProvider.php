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
     * @var Settings|null
     */
    private $settings;

    /**
     * Returns the settings of the main shop (id 1); sub shops use them as well, as in version 1.6.2.
     *
     * @return Settings
     */
    public function getSetting() {
        if ($this->settings instanceof Settings) {
            return $this->settings;
        }
        $settings = $this->mm->getRepository(Settings::class)->findOneBy(['shopId' => 1]);

        return $this->settings = $settings instanceof Settings ? $settings : new Settings();
    }

}
