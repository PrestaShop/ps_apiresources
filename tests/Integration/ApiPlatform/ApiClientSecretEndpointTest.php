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

use PrestaShop\PrestaShop\Core\Domain\ApiClient\ValueObject\ApiClientSecret;
use Symfony\Component\HttpFoundation\Response;

class ApiClientSecretEndpointTest extends ApiTestCase
{
    private const FORCED_SECRET = 'ForcedSecretValue1234567890abcdef';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::createApiClient(['api_client_read', 'api_client_write']);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'force secret endpoint' => ['PATCH', '/api-clients/1/secrets'];
        // The generation returns the scalar result of its command, from core 9.2.2
        if (self::isVersionAtLeast('9.2.2')) {
            yield 'generate secret endpoint' => ['POST', '/api-clients/1/secrets'];
        }
    }

    /**
     * The API client this test operates on is created through the API itself, so that no
     * fixture is built from the command bus or from raw SQL.
     */
    public function testCreateApiClient(): array
    {
        $apiClient = $this->createItem('/api-clients', [
            'clientId' => 'client_id_secret_test',
            'clientName' => 'Client name secret test',
            'description' => 'Client used by the secret endpoints test',
            'enabled' => true,
            'lifetime' => 3600,
            'scopes' => ['api_client_read'],
        ], ['api_client_write']);

        $this->assertEquals(['apiClientId', 'secret'], array_keys($apiClient));
        $this->assertGreaterThanOrEqual(ApiClientSecret::MIN_SIZE, strlen($apiClient['secret']));

        return $apiClient;
    }

    /**
     * @depends testCreateApiClient
     */
    public function testForceApiClientSecret(array $apiClient): array
    {
        // The secret is stored hashed, so there is nothing to read back: setting a known
        // secret answers an empty 204.
        $response = $this->partialUpdateItem(
            '/api-clients/' . $apiClient['apiClientId'] . '/secrets',
            ['secret' => self::FORCED_SECRET],
            ['api_client_write'],
            Response::HTTP_NO_CONTENT
        );

        $this->assertNull($response);
        // The new secret is the one the API client authenticates with, the previous one no longer works
        $this->assertSecretGrantsAccessToken(self::FORCED_SECRET);
        $this->assertSecretIsRejected($apiClient['secret']);

        return $apiClient;
    }

    public static function getInvalidSecrets(): iterable
    {
        // An empty array would be sent as an empty body, which is a JSON syntax error (400)
        yield 'blank secret' => [
            ['secret' => ''],
            [
                ['propertyPath' => 'secret', 'message' => 'This value should not be blank.'],
                ['propertyPath' => 'secret', 'message' => sprintf('This value is too short. It should have %d characters or more.', ApiClientSecret::MIN_SIZE)],
            ],
        ];
        yield 'too short secret' => [
            ['secret' => str_repeat('a', ApiClientSecret::MIN_SIZE - 1)],
            [['propertyPath' => 'secret', 'message' => sprintf('This value is too short. It should have %d characters or more.', ApiClientSecret::MIN_SIZE)]],
        ];
        yield 'too long secret' => [
            ['secret' => str_repeat('a', ApiClientSecret::MAX_SIZE + 1)],
            [['propertyPath' => 'secret', 'message' => sprintf('This value is too long. It should have %d characters or less.', ApiClientSecret::MAX_SIZE)]],
        ];
    }

    /**
     * The length is validated on the field before the command, so the secret sent is never
     * echoed back in the error.
     *
     * @depends testForceApiClientSecret
     *
     * @dataProvider getInvalidSecrets
     */
    public function testForceInvalidApiClientSecretIsRejected(array $data, array $expectedErrors, array $apiClient): void
    {
        $validationErrors = $this->partialUpdateItem(
            '/api-clients/' . $apiClient['apiClientId'] . '/secrets',
            $data,
            ['api_client_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );

        $this->assertIsArray($validationErrors);
        $this->assertValidationErrors($expectedErrors, $validationErrors);
        if (!empty($data['secret'])) {
            $this->assertStringNotContainsString($data['secret'], json_encode($validationErrors));
        }
    }

    /**
     * @depends testForceApiClientSecret
     */
    public function testForceMissingApiClientSecretIsRejected(array $apiClient): void
    {
        // An empty JSON object, sent as is: the helpers turn an empty array into an empty body
        $validationErrors = $this->requestApi(
            'PATCH',
            '/api-clients/' . $apiClient['apiClientId'] . '/secrets',
            null,
            ['api_client_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            ['body' => '{}', 'headers' => ['content-type' => 'application/json']]
        );

        $this->assertIsArray($validationErrors);
        $this->assertValidationErrors([
            ['propertyPath' => 'secret', 'message' => 'This value should not be blank.'],
        ], $validationErrors);
    }

    public function testForceSecretOfUnknownApiClient(): void
    {
        $this->partialUpdateItem(
            '/api-clients/999999/secrets',
            ['secret' => self::FORCED_SECRET],
            ['api_client_write'],
            Response::HTTP_NOT_FOUND
        );
    }

    public function testForceSecretOfZeroApiClientId(): void
    {
        $this->partialUpdateItem(
            '/api-clients/0/secrets',
            ['secret' => self::FORCED_SECRET],
            ['api_client_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    /**
     * Requires PrestaShop/PrestaShop#41964: GenerateApiClientSecretCommand returns the secret
     * as a scalar, which the core CommandProcessor cannot forward to the API resource without
     * that fix, merged in 9.2.2: the operation and this test are gated on that version.
     *
     * @depends testForceApiClientSecret
     */
    public function testGenerateApiClientSecret(array $apiClient): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');
        // The body is empty: the core generates the secret itself
        // Each call generates and saves a new secret: not idempotent, hence a POST
        $response = $this->createItem(
            '/api-clients/' . $apiClient['apiClientId'] . '/secrets',
            [],
            ['api_client_write'],
            Response::HTTP_CREATED
        );

        // This is the caller's only chance to read the generated secret, so the operation
        // returns it, unlike the PATCH above
        $this->assertEquals(
            [
                'apiClientId' => $apiClient['apiClientId'],
                'secret' => $response['secret'] ?? null,
            ],
            $response
        );

        $this->assertNotEquals(self::FORCED_SECRET, $response['secret']);
        $this->assertNotEquals($apiClient['secret'], $response['secret']);
        $this->assertGreaterThanOrEqual(ApiClientSecret::MIN_SIZE, strlen($response['secret']));
        $this->assertLessThanOrEqual(ApiClientSecret::MAX_SIZE, strlen($response['secret']));
        // The generated secret is saved: the API client authenticates with it, no longer with the forced one
        $this->assertSecretGrantsAccessToken($response['secret']);
        $this->assertSecretIsRejected(self::FORCED_SECRET);
    }

    public function testGenerateSecretOfUnknownApiClient(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $this->createItem(
            '/api-clients/999999/secrets',
            [],
            ['api_client_write'],
            Response::HTTP_NOT_FOUND
        );
    }

    public function testGenerateSecretOfZeroApiClientId(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $this->createItem(
            '/api-clients/0/secrets',
            [],
            ['api_client_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    private function assertSecretGrantsAccessToken(string $secret): void
    {
        $response = $this->requestAccessToken($secret, Response::HTTP_OK);

        $this->assertIsArray($response);
        $this->assertNotEmpty($response['access_token'] ?? null);
    }

    private function assertSecretIsRejected(string $secret): void
    {
        $response = $this->requestAccessToken($secret, Response::HTTP_UNAUTHORIZED);

        $this->assertIsArray($response);
        $this->assertEquals('invalid_client', $response['error'] ?? null);
    }

    private function requestAccessToken(string $secret, int $expectedStatus): array|string|null
    {
        return $this->requestApi('POST', '/access_token', null, [], $expectedStatus, [
            'extra' => ['parameters' => [
                'client_id' => 'client_id_secret_test',
                'client_secret' => $secret,
                'grant_type' => 'client_credentials',
                'scope' => ['api_client_read'],
            ]],
            'headers' => ['content-type' => 'application/x-www-form-urlencoded'],
        ]);
    }
}
