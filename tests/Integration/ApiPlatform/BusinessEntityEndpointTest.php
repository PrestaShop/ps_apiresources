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

namespace PsApiResourcesTest\Integration\ApiPlatform;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\AddBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityBillingAddress;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityIdentifier;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;
use Tests\Resources\Resetter\BusinessEntityResetter;
use Tests\Resources\Resetter\FeatureFlagResetter;
use Tests\Resources\Resetter\ShopResetter;

class BusinessEntityEndpointTest extends ApiTestCase
{
    private const SCOPES = ['business_entity_read'];
    private static int $entityId;
    private static int $addressId;
    private static int $identifierId;

    public static function setUpBeforeClass(): void
    {
        if (self::isVersionUnder('9.3.0')) {
            static::markTestSkipped('Business entities require PrestaShop 9.3.0.');

            return;
        }

        parent::setUpBeforeClass();
        self::resetTables();
        self::createApiClient(self::SCOPES);

        // @todo Use POST /business-entities when the creation endpoint is available (ps_apiresources#413).
        self::$entityId = self::addBusinessEntity('Alpine', BusinessEntityStatus::PENDING);
        self::addBusinessEntity('Baltic', BusinessEntityStatus::ACTIVE);
        $manager = self::getContainer()->get('doctrine')->getManager();
        $entity = $manager->find(BusinessEntity::class, self::$entityId);
        self::$addressId = $entity->getBusinessEntityAddresses()->first()->getAddressId();
        $identifier = (new BusinessIdentifier())->setLabel('Registration number');
        $manager->persist($identifier);
        $manager->persist((new BusinessEntityIdentifier())
            ->setBusinessEntity($entity)
            ->setBusinessIdentifier($identifier)
            ->setValue('REG-987'));
        $manager->flush();
        self::$identifierId = $identifier->getId();
    }

    private static function addBusinessEntity(string $name, BusinessEntityStatus $status): int
    {
        return self::getContainer()->get('prestashop.core.command_bus')->handle(new AddBusinessEntityCommand(
            name: $name,
            legalName: $name . ' Trading',
            externalRef: null,
            deliveryAuthorized: true,
            status: $status,
            shopId: 1,
            customerGroupId: 3,
            billingAddressAsShippingAddress: true,
            billingAddresses: [new BusinessEntityBillingAddress('Office', '12 rue Victor Hugo', null, 'Paris', '75001', 8, true, null)],
        ))->getValue();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        self::resetTables();
    }

    private static function resetTables(): void
    {
        BusinessEntityResetter::resetBusinessEntities();
        DatabaseDump::restoreTables(['business_identifier']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'item' => ['GET', '/business-entities/1'];
        yield 'details' => ['GET', '/business-entities/1/details'];
        yield 'list' => ['GET', '/business-entities'];
    }

    private function expectedEntity(): array
    {
        return [
            'businessEntityId' => self::$entityId,
            'name' => 'Alpine',
            'legalName' => 'Alpine Trading',
            'externalRef' => null,
            'deliveryAuthorized' => true,
            'status' => 'pending',
            'customerGroupId' => 3,
        ];
    }

    public function testGetBusinessEntity(): void
    {
        $this->assertEquals(
            $this->expectedEntity() + ['shopId' => 1],
            $this->getItem('/business-entities/' . self::$entityId, self::SCOPES)
        );
    }

    public function testGetBusinessEntityDetails(): void
    {
        $details = $this->getItem('/business-entities/' . self::$entityId . '/details', self::SCOPES);
        $address = [
            'addressId' => self::$addressId,
            'alias' => 'Office',
            'formattedAddress' => "12 rue Victor Hugo\n75001 Paris\nFrance",
            'addressType' => 'both',
            'default' => true,
        ];
        foreach (['createdAt', 'updatedAt'] as $date) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $details[$date]);
        }
        $this->assertEquals($this->expectedEntity() + [
            'statusLabel' => 'Pending',
            'createdAt' => $details['createdAt'],
            'updatedAt' => $details['updatedAt'],
            'linkedCustomersCount' => 0,
            'addressesCount' => 1,
            'customerGroupName' => 'Customer',
            'invoiceAddresses' => [$address],
            'deliveryAddresses' => [$address],
            'identifiers' => [[
                'businessIdentifierId' => self::$identifierId,
                'label' => 'Registration number',
                'value' => 'REG-987',
            ]],
        ], $details);
    }

    public function testListBusinessEntities(): void
    {
        $filters = ['legalName' => 'Alpine'];
        $this->assertEquals([
            'totalItems' => 1,
            'orderBy' => 'businessEntityId',
            'sortOrder' => 'asc',
            'limit' => 20,
            'offset' => 0,
            'filters' => $filters,
            'items' => [[
                'businessEntityId' => self::$entityId,
                'name' => 'Alpine',
                'legalName' => 'Alpine Trading',
                'status' => 'pending',
                'shopName' => 'test_shop',
                'linkedCustomersCount' => 0,
            ]],
        ], $this->listItems('/business-entities', self::SCOPES, $filters));
    }

    public function testStatusFilter(): void
    {
        $this->assertSame(1, $this->countItems('/business-entities', self::SCOPES, ['status' => 'pending']));
        $this->assertSame(0, $this->countItems('/business-entities', self::SCOPES, ['status' => 'rejected']));
    }

    public function testBusinessEntityPagination(): void
    {
        $page = $this->listItems('/business-entities?orderBy=legalName&sortOrder=desc&limit=1&offset=1', self::SCOPES, ['legalName' => 'Trading']);
        $this->assertSame(2, $page['totalItems']);
        $this->assertSame([self::$entityId], array_column($page['items'], 'businessEntityId'));
    }

    public function testReadsRespectShopContext(): void
    {
        try {
            self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
            self::getContainer()->get(FeatureFlagManager::class)->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
            $otherShopId = self::addShop('Other business entity shop', 1);

            $item = '/business-entities/' . self::$entityId;
            $this->getItem($item . '?shopId=' . $otherShopId, self::SCOPES, Response::HTTP_NOT_FOUND);
            $this->getItem($item . '/details?shopId=' . $otherShopId, self::SCOPES, Response::HTTP_NOT_FOUND);
            $this->assertSame(0, $this->countItems('/business-entities?shopId=' . $otherShopId, self::SCOPES));
            $this->assertSame(2, $this->countItems('/business-entities?allShops=1', self::SCOPES));
        } finally {
            FeatureFlagResetter::resetFeatureFlags();
            ShopResetter::resetShops();
            self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 0);
        }
    }

    public function testUnknownAndInvalidIds(): void
    {
        foreach (['', '/details'] as $suffix) {
            $this->getItem('/business-entities/99999' . $suffix, self::SCOPES, Response::HTTP_NOT_FOUND);
            $this->getItem('/business-entities/0' . $suffix, self::SCOPES, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
