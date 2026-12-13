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

namespace Shopware\Themes\Nuevo5;

use Doctrine\Common\Collections\ArrayCollection;
use Shopware\Components\Form\Container\FieldSet;
use Shopware\Components\Form\Container\Tab;
use Shopware\Components\Form\Container\TabContainer;
use Shopware\Components\Form\Field;
use Shopware\Components\Form\Interfaces\Container as ContainerInterface;
use Shopware\Components\Theme as BaseTheme;
use Shopware\Components\Theme\ConfigSet;

/**
 * Storefront theme "nuevo5": the theme "Responsive" with the colours, fonts and shapes of the nuevo5 CI and an
 * optional conversion header (a narrow bar with up to three benefits above the top bar).
 *
 * The theme only changes styles (theme variables below and own LESS files) and appends the conversion header to the
 * block "frontend_index_top_bar_container"; the template structure of "Responsive" stays as it is. New themes
 * should extend this theme ($extend = 'Nuevo5').
 *
 * The configuration of "Responsive" and "Bare" is injected into this theme (inheritanceConfig); createConfig()
 * replaces the default values of these fields with the values of self::COLOR_DEFAULTS and self::FONT_DEFAULTS and
 * adds the tab for the conversion header.
 */
class Theme extends BaseTheme
{
    /**
     * Number of benefits in the conversion header.
     */
    public const USP_COUNT = 3;

    /**
     * Icons of the icon font of "Responsive" offered for the benefits (CSS class => backend label snippet).
     */
    public const USP_ICONS = [
        'icon--check' => '__n5_icon_check__',
        'icon--truck' => '__n5_icon_truck__',
        'icon--box' => '__n5_icon_box__',
        'icon--lock' => '__n5_icon_lock__',
        'icon--creditcard' => '__n5_icon_creditcard__',
        'icon--service' => '__n5_icon_service__',
        'icon--chat' => '__n5_icon_chat__',
        'icon--phone' => '__n5_icon_phone__',
        'icon--mail' => '__n5_icon_mail__',
        'icon--clock' => '__n5_icon_clock__',
        'icon--location' => '__n5_icon_location__',
        'icon--star' => '__n5_icon_star__',
        'icon--thumbsup' => '__n5_icon_thumbsup__',
        'icon--heart' => '__n5_icon_heart__',
        'icon--tag' => '__n5_icon_tag__',
        'icon--info' => '__n5_icon_info__',
    ];

    /**
     * Default values of the colour fields of "Responsive" in this theme (nuevo5 CI).
     *
     * Contrasts (WCAG 2.1): see docs/handbuch/STICHPUNKTE.md, section "nuevo5-Theme".
     */
    public const COLOR_DEFAULTS = [
        'brand-primary' => '#0B6E69',
        'brand-primary-light' => '@brand-primary',
        'brand-secondary' => '#0F2524',
        'brand-secondary-dark' => '#0F2524',
        'gray' => '#F4F7F6',
        'gray-light' => '@gray',
        'gray-dark' => '#DCE4E2',
        'border-color' => '#DCE4E2',
        'highlight-success' => '#1B7F3B',
        'highlight-error' => '#B42318',
        'highlight-notice' => '#D33B07',
        'highlight-info' => '#0B6E69',
        'body-bg' => '#FFFFFF',
        'overlay-bg' => '#0F2524',
        'overlay-opacity' => '0.7',
        'text-color' => '#0F2524',
        'text-color-dark' => '#0F2524',
        'link-color' => '#0B6E69',
        'link-hover-color' => 'darken(@link-color, 8%)',
        'rating-star-color' => '#0B6E69',
        'btn-default-top-bg' => '#FFFFFF',
        'btn-default-bottom-bg' => '#FFFFFF',
        'btn-default-hover-bg' => '#F4F7F6',
        'btn-default-text-color' => '@text-color',
        'btn-default-hover-text-color' => '@brand-primary',
        'btn-default-border-color' => '#4A5A58',
        'btn-default-hover-border-color' => '@brand-primary',
        'btn-primary-top-bg' => '@brand-primary',
        'btn-primary-bottom-bg' => '@brand-primary',
        'btn-primary-hover-bg' => 'darken(@brand-primary, 6%)',
        'btn-primary-text-color' => '#FFFFFF',
        'btn-primary-hover-text-color' => '@btn-primary-text-color',
        'btn-secondary-top-bg' => '@brand-secondary',
        'btn-secondary-bottom-bg' => '@brand-secondary',
        'btn-secondary-hover-bg' => '@brand-primary',
        'btn-secondary-text-color' => '#FFFFFF',
        'btn-secondary-hover-text-color' => '@btn-secondary-text-color',
        'panel-header-bg' => '#F4F7F6',
        'panel-header-color' => '@text-color',
        'panel-border' => '@border-color',
        'panel-bg' => '#FFFFFF',
        'label-color' => '@text-color',
        'input-bg' => '#FFFFFF',
        'input-color' => '@text-color',
        'input-placeholder-color' => '#4A5A58',
        'input-border' => '#4A5A58',
        'input-focus-bg' => '#FFFFFF',
        'input-focus-border' => '@brand-primary',
        'input-focus-color' => '@text-color',
        'input-error-bg' => '#FFFFFF',
        'input-error-border' => '@highlight-error',
        'input-error-color' => '@highlight-error',
        'input-success-bg' => '#FFFFFF',
        'input-success-border' => '@highlight-success',
        'input-success-color' => '@text-color',
        'panel-table-header-bg' => '@panel-bg',
        'panel-table-header-color' => '@text-color-dark',
        'table-row-bg' => '#FFFFFF',
        'table-row-color' => '@text-color',
        'table-row-highlight-bg' => '#F4F7F6',
        'table-header-bg' => '@brand-secondary',
        'table-header-color' => '#FFFFFF',
        'badge-discount-bg' => '#D33B07',
        'badge-discount-color' => '#FFFFFF',
        'badge-newcomer-bg' => '@brand-primary',
        'badge-newcomer-color' => '#FFFFFF',
        'badge-recommendation-bg' => '@highlight-success',
        'badge-recommendation-color' => '#FFFFFF',
        'badge-download-bg' => '@brand-secondary',
        'badge-download-color' => '#FFFFFF',
    ];

    /**
     * Default values of the typography fields of "Responsive" in this theme: Space Grotesk (shipped with the theme)
     * for headlines and prices, the system font for body text.
     */
    public const FONT_DEFAULTS = [
        'font-base-stack' => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        'font-headline-stack' => '"Space Grotesk", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        'font-size-base' => 16,
        'font-base-weight' => 400,
        'font-light-weight' => 300,
        'font-bold-weight' => 700,
        'font-size-h1' => 36,
        'font-size-h2' => 28,
        'font-size-h3' => 22,
        'font-size-h4' => 18,
        'font-size-h5' => '@font-size-base',
        'font-size-h6' => 14,
        'panel-header-font-size' => 16,
        'label-font-size' => 14,
        'input-font-size' => 16,
        'btn-font-size' => 16,
        'btn-icon-size' => 12,
    ];

    /**
     * @var string
     */
    protected $extend = 'Responsive';

    /**
     * @var string
     */
    protected $name = '__theme_name__';

    /**
     * @var string
     */
    protected $description = '__theme_description__';

    /**
     * @var string
     */
    protected $author = '__author__';

    /**
     * @var string
     */
    protected $license = '__license__';

    /**
     * @var bool
     */
    protected $injectBeforePlugins = true;

    public function createConfig(TabContainer $container)
    {
        $this->applyDefaults($container, array_merge(self::COLOR_DEFAULTS, self::FONT_DEFAULTS));

        $container->addTab($this->createConversionHeaderTab());
    }

    /**
     * Colour set "nuevo5" in the theme manager: restores the colours of the nuevo5 CI. The colour sets of
     * "Responsive" stay available through the inherited configuration.
     */
    public function createConfigSets(ArrayCollection $collection)
    {
        $set = new ConfigSet();
        $set->setName('__color_scheme_nuevo5__')
            ->setDescription('__color_scheme_nuevo5_description__')
            ->setValues(self::COLOR_DEFAULTS);
        $collection->add($set);
    }

    /**
     * Replaces the default values of the injected fields of the parent themes.
     *
     * @param array<string, string|int> $defaults field name => default value
     */
    private function applyDefaults(ContainerInterface $container, array $defaults): void
    {
        foreach ($container->getElements() as $element) {
            if ($element instanceof ContainerInterface) {
                $this->applyDefaults($element, $defaults);
            } elseif ($element instanceof Field && \array_key_exists($element->getName(), $defaults)) {
                $element->setDefaultValue($defaults[$element->getName()]);
            }
        }
    }

    /**
     * Tab "Conversion header": switch and up to three benefits (text, optional link, icon). Off and empty by
     * default; the operator decides which statements the shop makes.
     */
    private function createConversionHeaderTab(): Tab
    {
        $tab = $this->createTab(
            'nuevo5_usp_tab',
            '__n5_usp_tab__',
            [
                'attributes' => [
                    'layout' => 'anchor',
                    'autoScroll' => true,
                    'padding' => '0',
                    'defaults' => ['anchor' => '100%'],
                ],
            ]
        );

        $fieldSet = $this->createFieldSet(
            'nuevo5_usp_general',
            '__n5_usp_fieldset_general__',
            ['attributes' => $this->getFieldSetAttributes()]
        );
        $fieldSet->addElement(
            $this->createCheckboxField(
                'n5UspActive',
                '__n5_usp_active__',
                false,
                ['attributes' => ['lessCompatible' => false, 'boxLabel' => '__n5_usp_active_description__']]
            )
        );
        $tab->addElement($fieldSet);

        $icons = [];
        foreach (self::USP_ICONS as $class => $label) {
            $icons[] = ['value' => $class, 'text' => $label];
        }

        for ($index = 1; $index <= self::USP_COUNT; ++$index) {
            $tab->addElement($this->createUspFieldSet($index, $icons));
        }

        return $tab;
    }

    /**
     * @param list<array{value: string, text: string}> $icons
     */
    private function createUspFieldSet(int $index, array $icons): FieldSet
    {
        $fieldSet = $this->createFieldSet(
            'nuevo5_usp_' . $index,
            '__n5_usp_fieldset_' . $index . '__',
            ['attributes' => $this->getFieldSetAttributes()]
        );

        $fieldSet->addElement(
            $this->createTextField(
                'n5Usp' . $index . 'Text',
                '__n5_usp_text__',
                '',
                ['attributes' => ['lessCompatible' => false, 'maxLength' => 80], 'help' => '__n5_usp_text_help__']
            )
        );
        $fieldSet->addElement(
            $this->createTextField(
                'n5Usp' . $index . 'Link',
                '__n5_usp_link__',
                '',
                ['attributes' => ['lessCompatible' => false], 'help' => '__n5_usp_link_help__']
            )
        );
        $fieldSet->addElement(
            $this->createSelectField(
                'n5Usp' . $index . 'Icon',
                '__n5_usp_icon__',
                'icon--check',
                $icons,
                ['attributes' => ['lessCompatible' => false]]
            )
        );

        return $fieldSet;
    }

    /**
     * @return array<string, mixed>
     */
    private function getFieldSetAttributes(): array
    {
        return [
            'padding' => '10',
            'margin' => '5',
            'layout' => 'anchor',
            'defaults' => ['labelWidth' => 155, 'anchor' => '100%'],
        ];
    }
}
