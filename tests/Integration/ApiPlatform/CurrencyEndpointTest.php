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

use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;

class CurrencyEndpointTest extends ApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        DatabaseDump::restoreTables(['currency', 'currency_lang', 'currency_shop']);
        self::createApiClient(['currency_write', 'currency_read']);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(['currency', 'currency_lang', 'currency_shop']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'create endpoint' => ['POST', '/currencies'];
        yield 'get endpoint' => ['GET', '/currencies/1'];
        yield 'update endpoint' => ['PATCH', '/currencies/1'];
        yield 'delete endpoint' => ['DELETE', '/currencies/1'];
        yield 'toggle status endpoint' => ['PUT', '/currencies/1/toggle-status'];
        yield 'bulk update status endpoint' => ['PATCH', '/currencies/bulk-update-status'];
        yield 'bulk delete endpoint' => ['DELETE', '/currencies/bulk-delete'];
        yield 'create unofficial endpoint' => ['POST', '/currencies/unofficials'];
        yield 'update unofficial endpoint' => ['PATCH', '/currencies/unofficials/999999'];
    }

    private array $lastCreatedCurrency = [];

    /**
     * The CLDR names of the CAD currency created by testAddCurrency, before any edit.
     */
    private static array $cadCldrNames = [];

    /**
     * Pins the whole CAD currency created by testAddCurrency. Its localized fields are filled from the CLDR
     * data of each installed language (en-US and the fr-FR of ApiTestCase): their key set is checked and
     * en-US is pinned. Both languages are written and pinned by testEditCurrency.
     */
    private function assertCadCurrency(int $currencyId, array $actual): void
    {
        $localizedFields = ['names', 'symbols', 'transformations'];
        $this->assertEquals(
            [
                'currencyId' => $currencyId,
                'isoCode' => 'CAD',
                'exchangeRate' => 1.3,
                'enabled' => true,
                'precision' => 2,
                'unofficial' => false,
                'shopIds' => [1],
            ],
            array_diff_key($actual, array_flip($localizedFields))
        );

        $this->assertSame('Canadian Dollar', $actual['names']['en-US']);
        $this->assertSame('$', $actual['symbols']['en-US']);
        $this->assertSame('', $actual['transformations']['en-US']);
        $locales = array_column(\Language::getLanguages(false), 'locale');
        foreach ($localizedFields as $field) {
            $this->assertEqualsCanonicalizing($locales, array_keys($actual[$field]));
        }
    }

    private function createCurrency(string $isoCode): int
    {
        $currency = $this->createItem('/currencies', [
            'isoCode' => $isoCode,
            'exchangeRate' => 1.3,
            'enabled' => true,
        ], ['currency_write']);
        $this->assertArrayHasKey('currencyId', $currency);
        $this->lastCreatedCurrency = $currency;

        return $currency['currencyId'];
    }

    /**
     * Unofficial currencies are created through their own endpoint, on the same resource:
     * the edit test used to seed one with a raw INSERT into ps_currency because the create
     * endpoint lived in another PR.
     */
    private function createUnofficialCurrency(string $isoCode): array
    {
        return $this->createItem('/currencies/unofficials', [
            'isoCode' => $isoCode,
            'exchangeRate' => 1.5,
            'enabled' => true,
            'precision' => 3,
            'names' => ['en-US' => $isoCode . ' coin', 'fr-FR' => 'Pièce ' . $isoCode],
            'symbols' => ['en-US' => $isoCode . '$', 'fr-FR' => $isoCode . ' FR'],
            'shopIds' => [1],
        ], ['currency_write']);
    }

    public function testAddCurrency(): int
    {
        // CAD is a valid ISO currency that is not the default one in the fixtures
        $currencyId = $this->createCurrency('CAD');

        // The create replays GetCurrencyForEditing and answers the full resource. No shopIds is sent,
        // so the currency is associated with the shop of the context.
        $this->assertCadCurrency($currencyId, $this->lastCreatedCurrency);
        self::$cadCldrNames = $this->lastCreatedCurrency['names'];

        return $currencyId;
    }

    /**
     * @depends testAddCurrency
     */
    public function testGetCurrency(int $currencyId): int
    {
        $this->assertCadCurrency($currencyId, $this->getItem('/currencies/' . $currencyId, ['currency_read']));

        return $currencyId;
    }

    /**
     * @depends testGetCurrency
     */
    public function testEditCurrency(int $currencyId): int
    {
        $before = $this->getItem('/currencies/' . $currencyId, ['currency_read']);

        $updated = $this->partialUpdateItem('/currencies/' . $currencyId, [
            'exchangeRate' => 2.5,
            'enabled' => true,
            'names' => ['en-US' => 'Canadian dollar EN', 'fr-FR' => 'Dollar canadien FR'],
            'symbols' => ['en-US' => 'CA$', 'fr-FR' => '$CA'],
        ], ['currency_write']);

        $this->assertEquals(
            [
                'exchangeRate' => 2.5,
                'names' => ['en-US' => 'Canadian dollar EN', 'fr-FR' => 'Dollar canadien FR'],
                'symbols' => ['en-US' => 'CA$', 'fr-FR' => '$CA'],
            ] + $before,
            $updated
        );
        $this->assertEquals($updated, $this->getItem('/currencies/' . $currencyId, ['currency_read']));

        return $currencyId;
    }

    /**
     * A localized field that is sent replaces all its languages: the core sets the whole map, then
     * fills the languages left out from the CLDR data, so the custom fr-FR name is lost. The symbols,
     * not sent, keep both custom values. The PATCH description says so.
     *
     * @depends testEditCurrency
     */
    public function testEditCurrencyWithOneLanguageResetsTheOthers(int $currencyId): int
    {
        $before = $this->getItem('/currencies/' . $currencyId, ['currency_read']);
        $this->assertSame('Dollar canadien FR', $before['names']['fr-FR']);

        $updated = $this->partialUpdateItem('/currencies/' . $currencyId, [
            'names' => ['en-US' => 'Canadian dollar EN edited'],
            'enabled' => true,
        ], ['currency_write']);

        $this->assertEquals(
            ['names' => ['en-US' => 'Canadian dollar EN edited', 'fr-FR' => self::$cadCldrNames['fr-FR']]] + $before,
            $updated
        );
        $this->assertEquals($updated, $this->getItem('/currencies/' . $currencyId, ['currency_read']));

        return $currencyId;
    }

    public function testEditUnknownCurrencyReturnsNotFound(): void
    {
        $this->partialUpdateItem('/currencies/999999', ['enabled' => true], ['currency_write'], Response::HTTP_NOT_FOUND);
    }

    /**
     * The core applies isEnabled() on every edit, so a PATCH without it would disable the currency.
     *
     * @depends testEditCurrencyWithOneLanguageResetsTheOthers
     */
    public function testEditCurrencyRequiresEnabled(int $currencyId): int
    {
        $response = $this->partialUpdateItem('/currencies/' . $currencyId, [
            'exchangeRate' => 3.0,
        ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertValidationErrors([
            ['propertyPath' => 'enabled', 'message' => 'This value is required on every update, omitting it would disable the currency.'],
        ], $response);
        $this->assertTrue($this->getItem('/currencies/' . $currencyId, ['currency_read'])['enabled']);

        return $currencyId;
    }

    /**
     * EditCurrencyCommand cannot change the ISO code of an official currency, so the field is
     * rejected rather than accepted and silently dropped.
     *
     * @depends testEditCurrencyRequiresEnabled
     */
    public function testEditCurrencyRejectsIsoCode(int $currencyId): int
    {
        $before = $this->getItem('/currencies/' . $currencyId, ['currency_read']);

        foreach (['CHF', ''] as $isoCode) {
            $response = $this->partialUpdateItem('/currencies/' . $currencyId, [
                'isoCode' => $isoCode,
                'enabled' => true,
            ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

            $this->assertValidationErrors([
                ['propertyPath' => 'isoCode', 'message' => 'The ISO code of an official currency cannot be changed.'],
            ], $response);
        }

        $this->assertEquals($before, $this->getItem('/currencies/' . $currencyId, ['currency_read']));

        return $currencyId;
    }

    /**
     * @depends testEditCurrencyRejectsIsoCode
     */
    public function testToggleCurrencyStatus(int $currencyId): int
    {
        // The toggle takes no body, flips the status and answers the updated currency, so two calls bring it back
        $expected = $this->getItem('/currencies/' . $currencyId, ['currency_read']);
        $this->assertTrue($expected['enabled']);

        $expected['enabled'] = false;
        $this->assertEquals($expected, $this->updateItem('/currencies/' . $currencyId . '/toggle-status', null, ['currency_write']));
        $this->assertEquals($expected, $this->getItem('/currencies/' . $currencyId, ['currency_read']));

        $expected['enabled'] = true;
        $this->assertEquals($expected, $this->updateItem('/currencies/' . $currencyId . '/toggle-status', null, ['currency_write']));
        $this->assertEquals($expected, $this->getItem('/currencies/' . $currencyId, ['currency_read']));

        $this->updateItem('/currencies/999999/toggle-status', null, ['currency_write'], Response::HTTP_NOT_FOUND);

        return $currencyId;
    }

    /**
     * @depends testToggleCurrencyStatus
     */
    public function testDeleteCurrency(int $currencyId): void
    {
        // A live currency cannot be created twice
        $this->createItem('/currencies', [
            'isoCode' => 'CAD',
            'exchangeRate' => 1.3,
            'enabled' => true,
        ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $return = $this->deleteItem('/currencies/' . $currencyId, ['currency_write']);
        $this->assertNull($return);

        $this->assertCurrencyIsDeleted($currencyId, 'CAD');

        $this->deleteItem('/currencies/999999', ['currency_write'], Response::HTTP_NOT_FOUND);
    }

    /**
     * Currencies are soft-deleted, and GetCurrencyForEditingHandler ignores the deleted flag, so a GET
     * still answers 200 with the deleted currency (core bug, the read back should be a 404). The flag
     * is observed through the create instead: the core refuses an ISO code held by a live currency,
     * and reuses the row of a deleted one, so the create answers the same id.
     */
    private function assertCurrencyIsDeleted(int $currencyId, string $isoCode): void
    {
        $this->assertSame($currencyId, $this->createCurrency($isoCode));
    }

    public function testBulkToggleAndDeleteCurrencies(): void
    {
        $firstId = $this->createCurrency('AUD');
        $secondId = $this->createCurrency('NZD');

        // Bulk disable
        $this->partialUpdateItem('/currencies/bulk-update-status', [
            'currencyIds' => [$firstId, $secondId],
            'enabled' => false,
        ], ['currency_write'], Response::HTTP_NO_CONTENT);

        $this->assertFalse($this->getItem('/currencies/' . $firstId, ['currency_read'])['enabled']);
        $this->assertFalse($this->getItem('/currencies/' . $secondId, ['currency_read'])['enabled']);

        // Bulk enable
        $this->partialUpdateItem('/currencies/bulk-update-status', [
            'currencyIds' => [$firstId, $secondId],
            'enabled' => true,
        ], ['currency_write'], Response::HTTP_NO_CONTENT);

        $this->assertTrue($this->getItem('/currencies/' . $firstId, ['currency_read'])['enabled']);
        $this->assertTrue($this->getItem('/currencies/' . $secondId, ['currency_read'])['enabled']);

        $this->bulkDeleteItems('/currencies/bulk-delete', [
            'currencyIds' => [$firstId, $secondId],
        ], ['currency_write'], Response::HTTP_NO_CONTENT);
        $this->assertCurrencyIsDeleted($firstId, 'AUD');
        $this->assertCurrencyIsDeleted($secondId, 'NZD');
    }

    /**
     * The bulk handlers process every valid id before they throw for the ones they could not process,
     * so a batch answering 422 has still changed the valid currencies.
     */
    public function testBulkActionsProcessTheValidIdsOfAFailedBatch(): void
    {
        $currencyId = $this->createItem('/currencies', [
            'isoCode' => 'SEK',
            'exchangeRate' => 1.3,
            'enabled' => false,
        ], ['currency_write'])['currencyId'];

        $this->partialUpdateItem('/currencies/bulk-update-status', [
            'currencyIds' => [$currencyId, 999999],
            'enabled' => true,
        ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertTrue($this->getItem('/currencies/' . $currencyId, ['currency_read'])['enabled']);

        $this->bulkDeleteItems('/currencies/bulk-delete', [
            'currencyIds' => [$currencyId, 999999],
        ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertCurrencyIsDeleted($currencyId, 'SEK');
    }

    /**
     * Both bulk handlers collect the ids they could not process and throw once for the batch.
     * Disabling an unknown id is the exception: the core skips any currency whose status already
     * matches the expected one, and an unknown currency has no status, so there is nothing to fail.
     */
    public function testBulkActionsWithUnknownIdAnswerUnprocessable(): void
    {
        $this->bulkDeleteItems('/currencies/bulk-delete', [
            'currencyIds' => [999999],
        ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->partialUpdateItem('/currencies/bulk-update-status', [
            'currencyIds' => [999999],
            'enabled' => true,
        ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testInvalidBulkCurrencies(): void
    {
        $operations = [
            ['DELETE', '/currencies/bulk-delete', []],
            ['PATCH', '/currencies/bulk-update-status', ['enabled' => true]],
        ];
        foreach ($operations as [$method, $url, $body]) {
            // The bulk commands cast each id with (int): "3abc" would act on currency 3
            $response = $this->requestApi($method, $url, ['currencyIds' => ['3abc']] + $body, ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertValidationErrors([
                ['propertyPath' => 'currencyIds[0]', 'message' => 'This value should be of type integer.'],
            ], $response);

            $response = $this->requestApi($method, $url, ['currencyIds' => []] + $body, ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertValidationErrors([
                ['propertyPath' => 'currencyIds', 'message' => 'This value should not be blank.'],
            ], $response);
        }

        $response = $this->partialUpdateItem('/currencies/bulk-update-status', ['currencyIds' => [1]], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertValidationErrors([
            ['propertyPath' => 'enabled', 'message' => 'This value should not be null.'],
        ], $response);
    }

    public function testInvalidCurrency(): void
    {
        // An empty isoCode violates the Create-group NotBlank constraint; exchangeRate
        // and enabled are provided so isoCode is the only expected violation.
        $response = $this->createItem('/currencies', [
            'isoCode' => '',
            'exchangeRate' => 1.0,
            'enabled' => true,
        ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertIsArray($response);
        $this->assertValidationErrors([
            ['propertyPath' => 'isoCode', 'message' => 'This value should not be blank.'],
        ], $response);
    }

    /**
     * The handlers cast each shop id with intval(): "2abc" would associate shop 2. An unknown shop is
     * not checked by the core (AbstractObjectModelHandler::associateWithShops()), so it cannot answer 404.
     */
    public function testInvalidShopIds(): void
    {
        $cases = [
            [['2abc'], 'shopIds[0]', 'This value should be of type integer.'],
            [[0], 'shopIds[0]', 'This value should be positive.'],
            [[], 'shopIds', 'This value should not be blank.'],
        ];
        foreach ($cases as [$shopIds, $propertyPath, $message]) {
            $response = $this->createItem('/currencies', [
                'isoCode' => 'CHF',
                'exchangeRate' => 1.0,
                'enabled' => true,
                'shopIds' => $shopIds,
            ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertValidationErrors([['propertyPath' => $propertyPath, 'message' => $message]], $response);

            $response = $this->partialUpdateItem('/currencies/1', [
                'enabled' => true,
                'shopIds' => $shopIds,
            ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertValidationErrors([['propertyPath' => $propertyPath, 'message' => $message]], $response);
        }
    }

    public function testInvalidUnofficialCurrency(): void
    {
        $response = $this->createItem('/currencies/unofficials', [
            'isoCode' => '',
            'exchangeRate' => 1.0,
            'enabled' => true,
        ], ['currency_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertValidationErrors([
            ['propertyPath' => 'isoCode', 'message' => 'This value should not be blank.'],
        ], $response);
    }

    public function testGetNonExistentCurrency(): void
    {
        $this->getItem('/currencies/999999', ['currency_read'], Response::HTTP_NOT_FOUND);
    }

    /**
     * The create response is all this test can assert, and the reason is a core bug worth
     * spelling out. The shopIds sent are kept.
     *
     * An unofficial currency has no numeric ISO code — that is what makes it unofficial — so
     * its numeric_iso_code column is NULL. CurrencyContextListener reads currencyId off the
     * request with $request->get(), which also looks in the route attributes, so any route
     * carrying a {currencyId} makes that currency the context one. Building the context then
     * fails, because CurrencyContext::__construct() types $numericIsoCode as a non nullable
     * string.
     *
     * Every request addressing an unofficial currency by id therefore answers 500, whatever
     * the endpoint: GET /currencies/{id}, PATCH /currencies/unofficials/{id}, DELETE. The
     * create is unaffected, because POST /currencies/unofficials carries no id.
     */
    public function testAddUnofficialCurrency(): void
    {
        // ABC is not a real ISO code, which is the point of an unofficial currency
        $currency = $this->createUnofficialCurrency('ABC');

        $this->assertIsInt($currency['currencyId']);
        $this->assertEquals(
            [
                'currencyId' => $currency['currencyId'],
                'isoCode' => 'ABC',
                'exchangeRate' => 1.5,
                'enabled' => true,
                'precision' => 3,
                'names' => ['en-US' => 'ABC coin', 'fr-FR' => 'Pièce ABC'],
                'symbols' => ['en-US' => 'ABC$', 'fr-FR' => 'ABC FR'],
                'transformations' => ['en-US' => '', 'fr-FR' => ''],
                'unofficial' => true,
                'shopIds' => [1],
            ],
            $currency
        );
    }

    public function testEditUnofficialCurrency(): void
    {
        $this->markTestSkipped(
            'Addressing an unofficial currency by id makes it the context currency, and its '
            . 'null numeric ISO code breaks CurrencyContext. See testAddUnofficialCurrency.'
        );
    }

    public function testEditUnknownUnofficialCurrencyReturnsNotFound(): void
    {
        $this->partialUpdateItem(
            '/currencies/unofficials/999999',
            ['isoCode' => 'ZZZ', 'enabled' => true],
            ['currency_write'],
            Response::HTTP_NOT_FOUND
        );
    }
}
