<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

declare(strict_types=1);

namespace PsApiResourcesTest\PHPStan;

/**
 * The core feature flags, and the CQRS classes and grids of the pages they hide. An operation relying on one of them is
 * experimental while the flag is beta, and gated by the version that made the flag stable afterwards
 * (see .ai/VERSIONS.md, "Endpoints of a page behind a feature flag").
 */
final class FeatureFlagRegistry
{
    public const BETA = 'beta';

    /**
     * Oldest core the module supports: a flag stable since then needs no minVersion.
     */
    public const OLDEST_SUPPORTED_CORE = '9.0.3';

    private const DOMAIN = 'PrestaShop\PrestaShop\Core\Domain\\';

    /**
     * - stability: BETA, or the PrestaShop version whose release made the flag stable
     * - cqrs: classes, or namespaces when they end with a backslash, relative to the core Domain namespace
     * - grids: grid data factory services
     * - unchangedSince: exceptions to the stability, the classes and grids of a stable flag whose contract was already
     *   final in an older version. Compare the class, its handler and its result in the core tags before adding one.
     *
     * A flag that hides nothing an endpoint can expose has no cqrs nor grids.
     */
    public const FLAGS = [
        'admin_api_experimental_endpoints' => ['stability' => self::BETA],
        'admin_api_multistore' => ['stability' => self::BETA],
        'carrier' => [
            'stability' => '9.0.0',
            'cqrs' => ['Carrier\\'],
            'grids' => ['prestashop.core.grid.data.factory.carrier', 'prestashop.core.grid.data.factory.carrier_decorator'],
        ],
        'catalog_price_rule' => [
            'stability' => self::BETA,
            'cqrs' => ['CatalogPriceRule\\'],
            'grids' => ['prestashop.core.grid.data.factory.catalog_price_rule', 'prestashop.core.grid.data.factory.catalog_price_rule_decorator'],
        ],
        'combination_feature_values' => [
            'stability' => self::BETA,
            'cqrs' => ['Product\Combination\FeatureValue\\'],
        ],
        'country' => [
            'stability' => '9.2.0',
            'cqrs' => ['Country\\'],
            'grids' => ['prestashop.core.grid.data.factory.country'],
            'unchangedSince' => [
                'Country\Command\DeleteCountryCommand' => '9.0.3',
                'prestashop.core.grid.data.factory.country' => '9.0.3',
            ],
        ],
        'customer_group' => [
            'stability' => self::BETA,
            'cqrs' => ['Customer\Group\\'],
            'grids' => ['prestashop.core.grid.data.factory.customer_groups'],
        ],
        'customer_threads' => [
            'stability' => self::BETA,
            'cqrs' => ['CustomerService\\'],
            'grids' => ['prestashop.core.grid.data.factory.customer_thread', 'prestashop.core.grid.data_provider.customer_thread_decorator'],
        ],
        'dashboard' => ['stability' => self::BETA],
        'discount' => [
            'stability' => self::BETA,
            'cqrs' => ['Discount\\', 'Product\Query\SearchProductsForFreeGift'],
            'grids' => ['prestashop.core.grid.data.factory.discount', 'prestashop.core.grid.data.factory.discount_decorator'],
        ],
        'email_body_translation' => [
            'stability' => '9.2.0',
            'cqrs' => [
                'MailTemplate\Command\EditEmailBodyTemplateCommand',
                'MailTemplate\Query\GetEmailBodyTemplateForEditing',
                'MailTemplate\Query\GetEmailBodyTemplatesForListing',
            ],
            'grids' => ['prestashop.core.grid.data_factory.email_body_template'],
        ],
        'front_container_v2' => ['stability' => self::BETA],
        'hook_module_v2' => [
            'stability' => '9.2.0',
            'cqrs' => [
                'Hook\Command\EditHookedModuleCommand',
                'Hook\Command\HookModuleCommand',
                'Hook\Query\GetPossibleHooksForModule',
            ],
        ],
        'import' => [
            'stability' => self::BETA,
            'cqrs' => ['Import\\'],
        ],
        'improved_b2b' => [
            'stability' => self::BETA,
            'cqrs' => ['B2bRole\\', 'BusinessEntity\\', 'CustomerB2b\\'],
            'grids' => ['prestashop.core.grid.data.factory.business_entity'],
        ],
        'improved_shipment' => [
            'stability' => self::BETA,
            // GetAvailableCarriers only feeds the split and edit forms of the shipments
            'cqrs' => ['Shipment\\', 'Carrier\Query\GetAvailableCarriers'],
        ],
        'merchandise_return' => [
            'stability' => '9.2.0',
            'cqrs' => ['OrderReturn\\'],
            'grids' => ['prestashop.core.grid.data_provider.order_return'],
            'unchangedSince' => [
                'OrderReturn\Command\UpdateOrderReturnStateCommand' => '9.0.3',
                'OrderReturn\Query\GetOrderReturnForEditing' => '9.0.3',
            ],
        ],
        'new_pricing' => ['stability' => self::BETA],
        'permission' => [
            'stability' => self::BETA,
            'cqrs' => ['Profile\Permission\\'],
        ],
        'quick_access' => [
            'stability' => '9.2.0',
            'cqrs' => ['QuickAccess\\'],
            'grids' => ['prestashop.core.grid.data_factory.quick_access'],
        ],
        'search_page' => [
            'stability' => self::BETA,
            'cqrs' => ['Search\\'],
        ],
        'stats' => ['stability' => self::BETA],
        'store' => [
            'stability' => '9.3.0',
            'cqrs' => ['Store\\'],
            'grids' => ['prestashop.core.grid.data.factory.store', 'PrestaShop\PrestaShop\Core\Grid\Data\Factory\StoreGridDataFactory'],
            'unchangedSince' => [
                'Store\Command\BulkDeleteStoreCommand' => '9.0.3',
                'Store\Command\BulkUpdateStoreStatusCommand' => '9.0.3',
                'Store\Command\DeleteStoreCommand' => '9.0.3',
                'Store\Command\ToggleStoreStatusCommand' => '9.0.3',
            ],
        ],
        'tag' => [
            'stability' => '9.2.0',
            'cqrs' => ['Tag\\'],
            'grids' => ['PrestaShop\PrestaShop\Core\Grid\Data\Factory\TagGridDataFactory'],
        ],
        'tax_rules_group' => [
            'stability' => '9.2.0',
            'cqrs' => ['TaxRulesGroup\\'],
            'grids' => ['prestashop.core.grid.data.factory.tax_rule', 'prestashop.core.grid.data.factory.tax_rules_group'],
            'unchangedSince' => [
                'TaxRulesGroup\Command\AddTaxRulesGroupCommand' => '9.0.3',
                'TaxRulesGroup\Command\BulkDeleteTaxRulesGroupCommand' => '9.0.3',
                'TaxRulesGroup\Command\BulkSetTaxRulesGroupStatusCommand' => '9.0.3',
                'TaxRulesGroup\Command\DeleteTaxRulesGroupCommand' => '9.0.3',
                'TaxRulesGroup\Command\EditTaxRulesGroupCommand' => '9.0.3',
                'TaxRulesGroup\Command\SetTaxRulesGroupStatusCommand' => '9.0.3',
                'TaxRulesGroup\Query\GetTaxRulesGroupForEditing' => '9.0.3',
                'prestashop.core.grid.data.factory.tax_rules_group' => '9.0.3',
            ],
        ],
    ];

    /**
     * Classes of a namespace above that a page without feature flag uses.
     */
    private const UNFLAGGED_CQRS = [
        // Product page
        'Carrier\Query\GetCarriersForProduct',
        'CatalogPriceRule\Query\GetCatalogPriceRuleListForProduct',
    ];

    public static function getFlagOfClass(string $className): ?string
    {
        $className = ltrim($className, '\\');
        if (!str_starts_with($className, self::DOMAIN)) {
            return null;
        }

        $className = substr($className, strlen(self::DOMAIN));
        if (in_array($className, self::UNFLAGGED_CQRS, true)) {
            return null;
        }

        // A class listed by name wins over the namespace of another flag
        $namespaceFlag = null;
        foreach (self::FLAGS as $flag => $definition) {
            foreach ($definition['cqrs'] ?? [] as $cqrs) {
                if ($cqrs === $className) {
                    return $flag;
                }
                if (str_ends_with($cqrs, '\\') && str_starts_with($className, $cqrs)) {
                    $namespaceFlag = $flag;
                }
            }
        }

        return $namespaceFlag;
    }

    public static function getFlagOfGrid(string $gridDataFactory): ?string
    {
        foreach (self::FLAGS as $flag => $definition) {
            if (in_array($gridDataFactory, $definition['grids'] ?? [], true)) {
                return $flag;
            }
        }

        return null;
    }

    /**
     * BETA, or the version from which the contract of a class or grid of the flag is stable.
     */
    public static function getStability(string $flag, string $classOrGrid): string
    {
        $definition = self::FLAGS[$flag];
        $classOrGrid = ltrim($classOrGrid, '\\');
        if (str_starts_with($classOrGrid, self::DOMAIN)) {
            $classOrGrid = substr($classOrGrid, strlen(self::DOMAIN));
        }

        return self::BETA === $definition['stability']
            ? self::BETA
            : $definition['unchangedSince'][$classOrGrid] ?? $definition['stability'];
    }

    /**
     * Compares the registry with the feature_flag.xml of the core develop branch.
     *
     * @return array{errors: list<string>, notices: list<string>}
     */
    public static function compareWithCore(string $featureFlagXml): array
    {
        $xml = simplexml_load_string($featureFlagXml);
        if (false === $xml || 0 === count($xml->entities->feature_flag)) {
            return ['errors' => ['No feature flag found in the XML of the core.'], 'notices' => []];
        }

        $errors = $notices = $coreFlags = [];
        foreach ($xml->entities->feature_flag as $featureFlag) {
            $name = (string) $featureFlag['name'];
            $coreStability = (string) $featureFlag['stability'];
            $coreFlags[] = $name;

            $stability = self::FLAGS[$name]['stability'] ?? null;
            if (null === $stability) {
                $errors[] = sprintf('The feature flag "%s" (%s) is missing: add it with the CQRS classes and grids of its page.', $name, $coreStability);
            } elseif (self::BETA === $coreStability && self::BETA !== $stability) {
                $errors[] = sprintf('The feature flag "%s" is beta in the core, not stable since %s.', $name, $stability);
            } elseif (self::BETA !== $coreStability && self::BETA === $stability) {
                $errors[] = sprintf('The feature flag "%s" is now stable in the core: replace beta by the version that carries the change, then the experimentalOperation of its endpoints by that minVersion.', $name);
            }
        }

        foreach (array_diff(array_keys(self::FLAGS), $coreFlags) as $name) {
            $notices[] = sprintf('The feature flag "%s" was removed from the core: its page is fully migrated, the entry can go.', $name);
        }

        return ['errors' => $errors, 'notices' => $notices];
    }
}
