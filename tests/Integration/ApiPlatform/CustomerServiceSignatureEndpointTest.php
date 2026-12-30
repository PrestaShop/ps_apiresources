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

class CustomerServiceSignatureEndpointTest extends ApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::createApiClient(['customer_service_read']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get signature endpoint' => ['GET', '/customer-services/signatures/1'];
    }

    public function testGetCustomerServiceSignature(): void
    {
        // The default signature of the installation, in English
        $this->assertEquals([
            'languageId' => 1,
            'signature' => "Dear Customer,\r\n\r\nRegards,\r\nCustomer service",
        ], $this->getItem('/customer-services/signatures/1', ['customer_service_read']));
    }

    public function testInvalidLanguageIdIsRejected(): void
    {
        $this->getItem('/customer-services/signatures/0', ['customer_service_read'], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
