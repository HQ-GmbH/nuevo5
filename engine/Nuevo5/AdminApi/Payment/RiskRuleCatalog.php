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

namespace Nuevo5\AdminApi\Payment;

use Closure;
use Enlight_Event_EventManager;
use LogicException;
use sAdmin;

/**
 * All risk rules the backend can offer: those of the shop and those described by plugins.
 */
class RiskRuleCatalog
{
    private const EVENT = 'Shopware_Modules_Admin_Execute_Risk_Rule_sRisk';

    /**
     * Name => [group, kind]
     */
    private const RULES = [
        'ORDERVALUEMORE' => ['order', RiskRule::AMOUNT],
        'ORDERVALUELESS' => ['order', RiskRule::AMOUNT],
        'ORDERPOSITIONSMORE' => ['order', RiskRule::INTEGER],
        'ARTICLESFROM' => ['order', RiskRule::CATEGORY],
        'ATTRIS' => ['order', RiskRule::ARTICLE_ATTRIBUTE],
        'ATTRISNOT' => ['order', RiskRule::ARTICLE_ATTRIBUTE],
        'NEWCUSTOMER' => ['customer', RiskRule::NONE],
        'CUSTOMERGROUPIS' => ['customer', RiskRule::CUSTOMER_GROUP],
        'CUSTOMERGROUPISNOT' => ['customer', RiskRule::CUSTOMER_GROUP],
        'LASTORDERLESS' => ['customer', RiskRule::INTEGER],
        'LASTORDERSLESS' => ['customer', RiskRule::INTEGER],
        'CUSTOMERNR' => ['customer', RiskRule::TEXT],
        'LASTNAME' => ['customer', RiskRule::PATTERN],
        'CUSTOMERATTRIS' => ['customer', RiskRule::CUSTOMER_ATTRIBUTE],
        'CUSTOMERATTRISNOT' => ['customer', RiskRule::CUSTOMER_ATTRIBUTE],
        'LANDIS' => ['address', RiskRule::COUNTRIES],
        'LANDISNOT' => ['address', RiskRule::COUNTRY],
        'BILLINGLANDIS' => ['address', RiskRule::COUNTRIES],
        'BILLINGLANDISNOT' => ['address', RiskRule::COUNTRY],
        'ZONEIS' => ['address', RiskRule::ZONE],
        'ZONEISNOT' => ['address', RiskRule::ZONE],
        'BILLINGZONEIS' => ['address', RiskRule::ZONE],
        'BILLINGZONEISNOT' => ['address', RiskRule::ZONE],
        'DIFFER' => ['address', RiskRule::NONE],
        'ZIPCODE' => ['address', RiskRule::ZIP],
        'BILLINGZIPCODE' => ['address', RiskRule::ZIP],
        'PREGSTREET' => ['address', RiskRule::PATTERN],
        'PREGBILLINGSTREET' => ['address', RiskRule::PATTERN],
        'DUNNINGLEVELONE' => ['payment_history', RiskRule::NONE],
        'DUNNINGLEVELTWO' => ['payment_history', RiskRule::NONE],
        'DUNNINGLEVELTHREE' => ['payment_history', RiskRule::NONE],
        'INKASSO' => ['payment_history', RiskRule::NONE],
        'SUBSHOP' => ['shop', RiskRule::SHOP],
        'SUBSHOPNOT' => ['shop', RiskRule::SHOP],
        'CURRENCIESISOIS' => ['shop', RiskRule::CURRENCY],
        'CURRENCIESISOISNOT' => ['shop', RiskRule::CURRENCY],
    ];

    /**
     * @var array<string, RiskRule>|null
     */
    private ?array $rules = null;

    /**
     * @param iterable<RiskRuleProvider> $providers
     * @param Closure(): object          $plugins   registers the events of plugins of the old kind
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly Enlight_Event_EventManager $events,
        private readonly Closure $plugins,
    ) {
    }

    /**
     * @return array<string, RiskRule> by name
     */
    public function all(): array
    {
        if ($this->rules === null) {
            $rules = [];
            foreach (self::RULES as $name => [$group, $kind]) {
                $rules[$name] = new RiskRule($name, $group, $kind);
            }
            foreach ($this->providers as $provider) {
                foreach ($provider->rules() as $rule) {
                    if (isset($rules[$rule->name]) || $rule->label === null) {
                        throw new LogicException(\sprintf('The risk rule "%s" of %s exists already or has no label.', $rule->name, $provider::class));
                    }
                    $rules[$rule->name] = $rule;
                }
            }
            $this->rules = $rules;
        }

        return $this->rules;
    }

    public function get(string $name): ?RiskRule
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * Whether the shop can run the rule. If not, e.g. because the plugin was removed, the checkout stops with an error.
     */
    public function isRunnable(string $name): bool
    {
        if (preg_match('/^\w+$/D', $name) !== 1) {
            return false;
        }
        if (method_exists(sAdmin::class, 'sRisk' . $name)) {
            return true;
        }
        ($this->plugins)();

        return $this->events->hasListeners(self::EVENT . $name);
    }
}
