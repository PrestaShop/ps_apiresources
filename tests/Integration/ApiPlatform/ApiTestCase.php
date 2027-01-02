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

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase as SymfonyApiTestCase;
use ApiPlatform\Symfony\Bundle\Test\Client;
use PrestaShop\PrestaShop\Core\Domain\ApiClient\Command\AddApiClientCommand;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Language\Command\AddLanguageCommand;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Version;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Tests\Resources\Resetter\ApiClientResetter;
use Tests\Resources\Resetter\LanguageResetter;

abstract class ApiTestCase extends SymfonyApiTestCase
{
    protected const CLIENT_ID = 'test_client_id';
    protected const CLIENT_NAME = 'test_client_name';

    protected static ?array $apiClients = null;
    protected static ?array $bearerTokens = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 0);
        ApiClientResetter::resetApiClient();
        // Always reset and install a new language, this way all endpoints must test their multi lang fields accurately
        LanguageResetter::resetLanguages();
        self::addLanguageByLocale('fr-FR');
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        LanguageResetter::resetLanguages();
        ApiClientResetter::resetApiClient();
        self::updateConfiguration('PS_ADMIN_API_FORCE_DEBUG_SECURED', 1);
        self::$apiClients = null;
        self::$bearerTokens = null;
    }

    /**
     * API endpoints are only available in the AdminApi application so we force using the proper kernel here.
     *
     * @return string
     */
    protected static function getKernelClass(): string
    {
        return \AdminAPIKernel::class;
    }

    protected static function bootKernel(array $options = []): KernelInterface
    {
        $bootKernel = parent::bootKernel($options);
        // We must define the global $kernel variable for legacy code to access the container (see SymfonyContainer::getInstance)
        global $kernel;
        $kernel = $bootKernel;

        return $bootKernel;
    }

    /**
     * @dataProvider getProtectedEndpoints
     *
     * @param string $method
     * @param string $uri
     */
    public function testProtectedEndpoints(string $method, string $uri, string $contentType = 'application/json'): void
    {
        $options['headers']['content-type'] = $contentType;
        // Check that endpoints are not accessible without a proper Bearer token
        $response = static::createClient([], $options)->request($method, $uri);
        self::assertResponseStatusCodeSame(401);

        $content = $response->getContent(false);
        $this->assertNotEmpty($content);
        $this->assertEquals('"No Authorization header provided"', $content);

        // Test same endpoint with a token but without scopes
        $emptyBearerToken = $this->getBearerToken();
        static::createClient([], $options)->request($method, $uri, ['auth_bearer' => $emptyBearerToken]);
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * You must provide a list of protected endpoints that will we automatically checked,
     * the test will check that the endpoints are not accessible when no token is specified
     * AND that they are not accessible when the no particular scope is specified.
     *
     * You should use yield return like this:
     *
     *  yield 'get endpoint' => [
     *      'GET',
     *      '/products/1',
     *  ];
     *
     * Since all Api Platform resources should likely have some protected endpoints this provider
     * method was made abstract to force its implementation. In the unlikely event you need to use
     * this class on a resouce with absolutely no protected endpoints you can still implement this
     * method and return new \EmptyIterator();
     *
     * @return iterable
     */
    abstract public static function getProtectedEndpoints(): iterable;

    protected static function createClient(array $kernelOptions = [], array $defaultOptions = []): Client
    {
        if (!isset($defaultOptions['headers']['accept'])) {
            $defaultOptions['headers']['accept'] = ['application/json'];
        }

        if (!isset($defaultOptions['headers']['content-type'])) {
            $defaultOptions['headers']['content-type'] = ['application/json'];
        }

        return parent::createClient($kernelOptions, $defaultOptions);
    }

    /**
     * Skips the test when the PrestaShop core version is lower than the required minimum version. Useful
     * for endpoints relying on the minVersion extra property: on older cores they are filtered out (404),
     * so their tests can only run on core versions that actually expose them.
     */
    protected function markTestSkippedByMinVersion(string $minVersion): void
    {
        if (version_compare(Version::VERSION, $minVersion, '<')) {
            static::markTestSkipped(sprintf('This test requires PrestaShop >= %s (current core version: %s)', $minVersion, Version::VERSION));
        }
    }

    protected static function isVersionAtLeast(string $minVersion): bool
    {
        return version_compare(Version::VERSION, $minVersion, '>=');
    }

    protected static function isVersionUnder(string $minVersion): bool
    {
        return version_compare(Version::VERSION, $minVersion, '<');
    }

    /**
     * Get bearer token with the requested scopes, if not ApiClient exists that can use these scopes
     * it is automatically created.
     */
    protected function getBearerToken(array $scopes = []): string
    {
        if (null === static::$bearerTokens) {
            static::$bearerTokens = [];
        }

        // If a token with these scopes already exists then we reuse it, it prevents requesting the /access_token API all the time
        foreach (static::$bearerTokens as $bearerToken) {
            $containsAllScopes = count(array_intersect($bearerToken['scopes'], $scopes)) === count($scopes);
            if ($containsAllScopes) {
                return $bearerToken['token'];
            }
        }

        // No token was found that can use all the request scopes so we create a new one
        $apiClient = static::getApiClientWithScopes($scopes);
        $parameters = ['parameters' => [
            'client_id' => $apiClient['client_id'],
            'client_secret' => $apiClient['secret'],
            'grant_type' => 'client_credentials',
            'scope' => $scopes,
        ]];
        $options = [
            'extra' => $parameters,
            'headers' => [
                'content-type' => 'application/x-www-form-urlencoded',
            ],
        ];
        $bearerToken = $this->requestApi('POST', '/access_token', null, [], Response::HTTP_OK, $options)['access_token'];

        // Cache the bearer token with associated scopes
        static::$bearerTokens[] = [
            'token' => $bearerToken,
            'scopes' => $scopes,
        ];

        return $bearerToken;
    }

    /**
     * A real API request starts in a new PHP process, the tests send all of them from this one.
     */
    protected static function resetLegacyStaticCaches(): void
    {
        \Product::flushPriceCache();
        \SpecificPrice::flushCache();
        \Configuration::resetStaticCache();
        \Cache::clear();
        \Cart::resetStaticCache();
        \Carrier::resetStaticCache();
        \CartRule::resetStaticCache();
        \Currency::resetStaticCache();
        \Pack::resetStaticCache();
        \Customer::resetAddressCache();
        \Address::resetStaticCache();
        \ObjectModel::resetStaticCache();
        \Tools::resetStaticCache();
        \Cache::clean('*');
    }

    /**
     * @param string $httpMethod HTTP method to use (GET, POST, PATCH, PUT, DELETE)
     * @param string $endPointUrl HTTP url for the requested endpoint
     * @param array|null $data Flatten array data that will be sent as JSON (null if no JSON is sent)
     * @param array $scopes List of scopes to use for this request, a Bearer token will be requested based on the list and use for the request
     * @param int|null $expectedHttpCode Expected HTTP code, by default it will be inferred based on the HTTP method used but you can specify it (especially when you want to assert requests that will return error codes)
     * @param array|null $requestOptions Specify custom options for the request (useful to change the content-type, upload files, ...))
     *
     * @return array|string|null JSON response is returned as an array, unless it only contains one string message, null is returned for NoContent responses
     */
    protected function requestApi(string $httpMethod, string $endPointUrl, ?array $data = null, array $scopes = [], ?int $expectedHttpCode = null, ?array $requestOptions = null): array|string|null
    {
        $options = [];
        if (!empty($scopes)) {
            $bearerToken = $this->getBearerToken($scopes);
            $options['auth_bearer'] = $bearerToken;
        }

        // JSON option is only set when the JSON is not empty
        if (!empty($data)) {
            $options['json'] = $data;
        }

        // Merge additional options if present
        if (null !== $requestOptions) {
            $options = array_merge($options, $requestOptions);
        }

        // Same legacy context as a real API request: no employee nor cart, which test fixtures may have set
        self::resetLegacyStaticCaches();
        $legacyContext = \Context::getContext();
        $testEmployee = $legacyContext->employee;
        $testCart = $legacyContext->cart;
        $legacyContext->employee = null;
        $legacyContext->cart = null;
        try {
            $response = static::createClient()->request($httpMethod, $endPointUrl, $options);
        } finally {
            $legacyContext->employee = $testEmployee;
            $legacyContext->cart = $testCart;
        }

        // Unless you mean to test a specific code (for invalid requests mostly) the expected code can be deduced from the
        // HTTP method by convention
        if (null === $expectedHttpCode) {
            $expectedHttpCode = match ($httpMethod) {
                Request::METHOD_POST => Response::HTTP_CREATED,
                Request::METHOD_DELETE => Response::HTTP_NO_CONTENT,
                default => Response::HTTP_OK,
            };
        }

        self::assertResponseStatusCodeSame($expectedHttpCode);
        $content = $response->getContent(false);

        // Some endpoint returns no content (204 code should be used in this case)
        if (empty($content)) {
            $this->assertEquals(Response::HTTP_NO_CONTENT, $response->getStatusCode());

            return null;
        }

        $decodedResponse = json_decode($content, true);
        $this->assertNotFalse($decodedResponse);

        // The status of an error payload is the one of the response from core 9.2.2 (500 before, whatever the mapping)
        if ($expectedHttpCode >= Response::HTTP_BAD_REQUEST && is_array($decodedResponse) && array_key_exists('status', $decodedResponse) && self::isVersionAtLeast('9.2.2')) {
            $this->assertSame($expectedHttpCode, $decodedResponse['status']);
        }

        return $decodedResponse;
    }

    /**
     * Performs a GET request to get a single item.
     */
    protected function getItem(string $endPointUrl, array $scopes = [], ?int $expectedHttpCode = null, ?array $requestOptions = null): array|string|null
    {
        return $this->requestApi(Request::METHOD_GET, $endPointUrl, null, $scopes, $expectedHttpCode, $requestOptions);
    }

    /**
     * Performs a POST request to create an item
     */
    protected function createItem(string $endPointUrl, ?array $data, array $scopes = [], ?int $expectedHttpCode = null, ?array $requestOptions = null): array|string|null
    {
        return $this->requestApi(Request::METHOD_POST, $endPointUrl, $data, $scopes, $expectedHttpCode, $requestOptions);
    }

    /**
     * Performs a PATCH request to partially update an item
     */
    protected function partialUpdateItem(string $endPointUrl, ?array $data, array $scopes = [], ?int $expectedHttpCode = null, ?array $requestOptions = null): array|string|null
    {
        return $this->requestApi(Request::METHOD_PATCH, $endPointUrl, $data, $scopes, $expectedHttpCode, $requestOptions);
    }

    /**
     * Performs a PUT request to completely update an item
     */
    protected function updateItem(string $endPointUrl, ?array $data, array $scopes = [], ?int $expectedHttpCode = null, ?array $requestOptions = null): array|string|null
    {
        return $this->requestApi(Request::METHOD_PUT, $endPointUrl, $data, $scopes, $expectedHttpCode, $requestOptions);
    }

    /**
     * Performs a DELETE request to delete an item
     */
    protected function deleteItem(string $endPointUrl, array $scopes = [], ?int $expectedHttpCode = null, ?array $requestOptions = null): array|string|null
    {
        return $this->requestApi(Request::METHOD_DELETE, $endPointUrl, null, $scopes, $expectedHttpCode, $requestOptions);
    }

    /**
     * Performs a DELETE request to delete multiple items, which requires passing some data
     */
    protected function bulkDeleteItems(string $endPointUrl, ?array $data, array $scopes = [], ?int $expectedHttpCode = null, ?array $requestOptions = null): array|string|null
    {
        return $this->requestApi(Request::METHOD_DELETE, $endPointUrl, $data, $scopes, $expectedHttpCode, $requestOptions);
    }

    protected function bulkCommandItemsWithExpectedErrors(string $httpMethod, string $endPointUrl, ?array $data, ?array $expectedErrors, array $scopes = [], ?array $requestOptions = null): array|string|null
    {
        // In 9.1, we added a new normalizer to handle bulk command exceptions and return a 207 code with details about each error.
        // If the normalizer is not present, it means we are on an older version and the API will return a 422 code with a generic error message,
        // so we adapt our assertions based on the normalizer presence.
        $newNormalizer = class_exists("PrestaShopBundle\ApiPlatform\Normalizer\BulkCommandExceptionNormalizer");
        $expectedHttpCode = $newNormalizer ? Response::HTTP_MULTI_STATUS : Response::HTTP_UNPROCESSABLE_ENTITY;

        $responseData = $this->requestApi($httpMethod, $endPointUrl, $data, $scopes, $expectedHttpCode, $requestOptions);

        if ($newNormalizer && null !== $expectedErrors) {
            $this->assertArrayHasKey('errors', $responseData);
            $this->assertIsArray($responseData['errors']);
            $this->assertEquals($expectedErrors, $responseData['errors']);
        }

        return $responseData;
    }

    /**
     * Performs a GET request to list some items, returned data is paginated
     */
    protected function listItems(string $listUrl, array $scopes = [], array $filters = []): array
    {
        $decodedResponse = $this->requestApi('GET', $listUrl, null, [], Response::HTTP_OK, [
            'auth_bearer' => $this->getBearerToken($scopes),
            'extra' => [
                'parameters' => [
                    'filters' => $filters,
                ],
            ],
        ]);
        $this->assertArrayHasKey('totalItems', $decodedResponse);
        $this->assertArrayHasKey('sortOrder', $decodedResponse);
        $this->assertArrayHasKey('limit', $decodedResponse);
        $this->assertArrayHasKey('filters', $decodedResponse);
        $this->assertArrayHasKey('items', $decodedResponse);

        return $decodedResponse;
    }

    /**
     * Performs a GET request to list some items, but simply return the count
     */
    protected function countItems(string $listUrl, array $scopes = [], array $filters = []): int
    {
        $list = $this->listItems($listUrl, $scopes, $filters);

        return $list['totalItems'];
    }

    protected function prepareUploadedFile(string $assetFilePath): UploadedFile
    {
        // Uploaded file must be a temporary copy because the file will be moved by the API
        $tmpUploadedImagePath = rtrim(sys_get_temp_dir(), '/') . '/' . basename($assetFilePath);
        copy($assetFilePath, $tmpUploadedImagePath);

        return new UploadedFile($tmpUploadedImagePath, basename($assetFilePath));
    }

    /**
     * Sends [0, "3abc"] as the integer list $field ([-1, "3abc"] when 0 is allowed) and expects one violation
     * per element, the type checked before the sign (.ai/ERRORS.md, "Validation"). A list whose sign is not
     * checked (not an id list, negative values allowed) sends ["3abc"] and expects the type violation only.
     * The violations of the other fields of the payload are ignored.
     */
    protected function assertIntegerListRejected(
        string $httpMethod,
        string $endPointUrl,
        string $field,
        array $scopes,
        bool $zeroAllowed = false,
        bool $signChecked = true,
        ?array $requestOptions = null,
    ): void {
        $invalidList = $signChecked ? [$zeroAllowed ? -1 : 0, '3abc'] : ['3abc'];
        $response = $this->requestApi($httpMethod, $endPointUrl, [$field => $invalidList], $scopes, Response::HTTP_UNPROCESSABLE_ENTITY, $requestOptions);

        $listViolations = array_values(array_filter(
            $response,
            static fn (array $violation): bool => str_starts_with($violation['propertyPath'], $field . '[')
        ));
        $this->assertCount(count($invalidList), $listViolations, sprintf('%s %s: one violation per invalid element of %s: %s', $httpMethod, $endPointUrl, $field, var_export($listViolations, true)));
        if ($signChecked) {
            $this->assertSame($field . '[0]', $listViolations[0]['propertyPath']);
            $this->assertSame($zeroAllowed ? 'This value should be either positive or zero.' : 'This value should be positive.', $listViolations[0]['message']);
        }
        $typeViolation = $listViolations[count($invalidList) - 1];
        $this->assertSame(sprintf('%s[%d]', $field, count($invalidList) - 1), $typeViolation['propertyPath']);
        $this->assertStringStartsWith('This value should be of type ', $typeViolation['message']);
    }

    protected function assertValidationErrors(array $expectedErrors, array $responseErrors): void
    {
        foreach ($responseErrors as $errorDetail) {
            $this->assertArrayHasKey('propertyPath', $errorDetail);
            $this->assertArrayHasKey('message', $errorDetail);
            $this->assertArrayHasKey('code', $errorDetail);

            $errorFound = false;
            foreach ($expectedErrors as $expectedError) {
                if (
                    (empty($expectedError['message']) || $expectedError['message'] === $errorDetail['message'])
                    && (empty($expectedError['propertyPath']) || $expectedError['propertyPath'] === $errorDetail['propertyPath'])
                ) {
                    $errorFound = true;
                    break;
                }
            }

            $this->assertTrue($errorFound, 'Found error that was not expected: ' . var_export($errorDetail, true));
        }

        foreach ($expectedErrors as $expectedError) {
            $errorFound = false;
            foreach ($responseErrors as $errorDetail) {
                if (
                    (empty($expectedError['message']) || $expectedError['message'] === $errorDetail['message'])
                    && (empty($expectedError['propertyPath']) || $expectedError['propertyPath'] === $errorDetail['propertyPath'])
                ) {
                    $errorFound = true;
                    break;
                }
            }

            $this->assertTrue($errorFound, 'Could not find expected error: ' . var_export($expectedError, true));
        }
    }

    protected static function createApiClient(array $scopes = [], int $lifetime = 10000): array
    {
        $apiClient = [
            'client_name' => md5(implode(',', $scopes)),
            'client_id' => md5(implode(',', $scopes)),
            'scopes' => $scopes,
        ];

        $command = new AddApiClientCommand(
            $apiClient['client_name'],
            $apiClient['client_id'],
            true,
            '',
            $lifetime,
            $scopes
        );

        $container = static::createClient()->getContainer();
        $commandBus = $container->get('prestashop.core.command_bus');
        $createdApiClient = $commandBus->handle($command);

        $apiClient['secret'] = $createdApiClient->getSecret();
        self::$apiClients[] = $apiClient;

        return $apiClient;
    }

    /**
     * Get an API client that has permissions over the provided scopes, create it if it doesn't exist.
     */
    protected static function getApiClientWithScopes(array $scopes = []): array
    {
        if (null === self::$apiClients) {
            self::$apiClients = [];
        }

        foreach (static::$apiClients as $apiClient) {
            $containsAllScopes = count(array_intersect($apiClient['scopes'], $scopes)) === count($scopes);
            if ($containsAllScopes) {
                return $apiClient;
            }
        }

        // API Client with all the scopes was not found so we create a new one with the required scopes
        return self::createApiClient($scopes);
    }

    protected static function addLanguageByLocale(string $locale): int
    {
        $isoCode = substr($locale, 0, strpos($locale, '-'));

        // Copy resource assets into tmp folder to mimic an upload file path
        $flagImage = __DIR__ . '/../../Resources/assets/lang/' . $isoCode . '.jpg';
        if (!file_exists($flagImage)) {
            $flagImage = __DIR__ . '/../../Resources/assets/lang/en.jpg';
        }

        $tmpFlagImage = sys_get_temp_dir() . '/' . $isoCode . '.jpg';
        $tmpNoPictureImage = sys_get_temp_dir() . '/' . $isoCode . '-no-picture.jpg';
        copy($flagImage, $tmpFlagImage);
        copy($flagImage, $tmpNoPictureImage);

        $command = new AddLanguageCommand(
            $locale,
            $isoCode,
            $locale,
            'd/m/Y',
            'd/m/Y H:i:s',
            $tmpFlagImage,
            $tmpNoPictureImage,
            false,
            true,
            [1]
        );

        $container = static::createClient()->getContainer();
        $commandBus = $container->get('prestashop.core.command_bus');

        return $commandBus->handle($command)->getValue();
    }

    protected static function addShopGroup(string $groupName, ?string $color = null): int
    {
        $shopGroup = new \ShopGroup();
        $shopGroup->name = $groupName;
        $shopGroup->active = true;

        if ($color !== null) {
            $shopGroup->color = $color;
        }

        if (!$shopGroup->add()) {
            throw new \RuntimeException('Could not create shop group');
        }

        return (int) $shopGroup->id;
    }

    protected static function addShop(string $shopName, int $shopGroupId, ?string $color = null): int
    {
        $shop = new \Shop();
        $shop->active = true;
        $shop->id_shop_group = $shopGroupId;
        // 2 : ID Category for "Home" in database
        $shop->id_category = 2;
        $shop->theme_name = _THEME_NAME_;
        $shop->name = $shopName;
        if ($color !== null) {
            $shop->color = $color;
        }

        if (!$shop->add()) {
            throw new \RuntimeException('Could not create shop');
        }
        $shop->setTheme();
        \Shop::resetContext();
        \Shop::resetStaticCache();

        return (int) $shop->id;
    }

    protected static function updateConfiguration(string $configurationKey, $value, ?ShopConstraint $shopConstraint = null): void
    {
        self::getContainer()->get(ShopConfigurationInterface::class)->set($configurationKey, $value, $shopConstraint ?: ShopConstraint::allShops());
        \Configuration::resetStaticCache();
    }
}
