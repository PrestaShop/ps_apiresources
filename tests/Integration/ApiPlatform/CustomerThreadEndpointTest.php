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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\DatabaseDump;

class CustomerThreadEndpointTest extends ApiTestCase
{
    private const FIRST_MESSAGE = 'Hello, I have a question about my order.';

    // Older than any reply, so the messages are always read in the same order
    private const FIRST_MESSAGE_DATE = '2024-01-10 10:00:00';

    private const REPLY = 'Thanks for reaching out, here is our reply.';

    private static int $originalMailMethod;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::resetTables();
        self::createApiClient(['customer_service_read', 'customer_service_write']);

        // Replying sends an email: disable the transport so it succeeds without an SMTP server.
        self::$originalMailMethod = (int) \Configuration::get('PS_MAIL_METHOD');
        \Configuration::updateValue('PS_MAIL_METHOD', \Mail::METHOD_DISABLE);
    }

    public static function tearDownAfterClass(): void
    {
        \Configuration::updateValue('PS_MAIL_METHOD', self::$originalMailMethod);

        parent::tearDownAfterClass();
        self::resetTables();
    }

    protected static function resetTables(): void
    {
        DatabaseDump::restoreTables([
            'customer_thread',
            'customer_message',
        ]);
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get details endpoint' => ['GET', '/customer-threads/1/details'];
        yield 'set-status endpoint' => ['PUT', '/customer-threads/1/set-status'];
        yield 'reply endpoint' => ['POST', '/customer-threads/1/messages'];
        yield 'delete endpoint' => ['DELETE', '/customer-threads/1'];
        yield 'bulk delete endpoint' => ['DELETE', '/customer-threads/bulk-delete'];
    }

    /**
     * Customer threads are created by the front-office contact form: the CustomerService
     * domain exposes no "add thread" command, so there is no Admin API way to create one and
     * this is the single place where a fixture cannot come from the API. Everything the tests
     * below assert goes back through the API.
     */
    private function seedCustomerThread(string $status = 'open'): int
    {
        $thread = new \CustomerThread();
        $thread->id_lang = 1;
        $thread->id_contact = 1;
        $thread->id_shop = 1;
        $thread->id_customer = 0;
        $thread->id_order = 0;
        $thread->email = 'thread-test@example.com';
        // The column is 12 chars wide
        $thread->token = bin2hex(random_bytes(6));
        $thread->status = $status;
        $thread->add();

        // A contact form thread always starts with the customer's message
        $message = new \CustomerMessage();
        $message->id_customer_thread = (int) $thread->id;
        $message->id_employee = 0;
        $message->message = self::FIRST_MESSAGE;
        $message->private = false;
        $message->date_add = self::FIRST_MESSAGE_DATE;
        $message->date_upd = self::FIRST_MESSAGE_DATE;
        $message->add(false);

        return (int) $thread->id;
    }

    private function getDetails(int $customerThreadId): array
    {
        return $this->getItem('/customer-threads/' . $customerThreadId . '/details', ['customer_service_read']);
    }

    /**
     * The whole details of a seeded thread: the last message of the thread comes first in the timeline.
     */
    private function expectedDetails(int $customerThreadId, string $status = 'open', ?array $reply = null): array
    {
        $statusAction = static fn (string $action, string $label): array => [
            'label' => $label,
            'value' => $action,
        ];
        $timelineItem = static fn (string $recipient, string $message, string $date): array => [
            'content' => 'Message to: <span class="badge badge-primary rounded">' . $recipient . '</span><br/>' . $message,
            'icon' => 'email',
            'arrow' => 'left',
            'date' => $date,
            'color' => '',
            'relatedOrderId' => null,
        ];

        $details = [
            'customerThreadId' => $customerThreadId,
            'languageId' => 1,
            'actions' => ('closed' === $status
                ? ['open' => $statusAction('open', 'Re-open')]
                : ['closed' => $statusAction('closed', 'Mark as "handled"')]
            ) + [
                'pending1' => $statusAction('pending1', 'Mark as "pending 1" (will be answered later)'),
                'pending2' => $statusAction('pending2', 'Mark as "pending 2" (will be answered later)'),
            ],
            'customerInformation' => [
                'customerId' => null,
                'firstName' => null,
                'lastName' => null,
                'email' => 'thread-test@example.com',
                'validatedOrdersCount' => null,
                'validatedOrdersAmount' => null,
                'customerSinceDate' => null,
            ],
            'contactName' => 'Webmaster',
            'messages' => [
                [
                    'type' => 'customer',
                    'message' => self::FIRST_MESSAGE,
                    'date' => self::FIRST_MESSAGE_DATE,
                    'employeeImage' => null,
                    'employeeName' => null,
                    'customerName' => null,
                    'attachmentFile' => null,
                    'productId' => null,
                    'productName' => null,
                ],
            ],
            'timeline' => ['timelineItems' => [$timelineItem('Webmaster', self::FIRST_MESSAGE, self::FIRST_MESSAGE_DATE)]],
        ];

        if (null !== $reply) {
            // Before PrestaShop 9.2.2 the core ignores the employee id: the reply has no author and is read as a customer message
            $hasEmployee = self::isVersionAtLeast('9.2.2');
            $details['messages'][] = [
                'type' => $hasEmployee ? 'employee' : 'customer',
                'message' => self::REPLY,
                'date' => $reply['date'],
                'employeeImage' => $reply['employeeImage'],
                'employeeName' => $hasEmployee ? 'Puffin Mummy' : null,
                'customerName' => null,
                'attachmentFile' => null,
                'productId' => null,
                'productName' => null,
            ];
            // The thread belongs to no customer: the recipient of the reply has no name
            array_unshift($details['timeline']['timelineItems'], $timelineItem($hasEmployee ? '' : 'Webmaster', self::REPLY, $reply['date']));
        }

        return $details;
    }

    public function testGetCustomerThreadDetails(): void
    {
        $customerThreadId = $this->seedCustomerThread();

        $this->assertEquals($this->expectedDetails($customerThreadId), $this->getDetails($customerThreadId));
    }

    public function testGetNonExistentCustomerThreadDetails(): void
    {
        $this->requestApi('GET', '/customer-threads/999999/details', null, ['customer_service_read'], Response::HTTP_NOT_FOUND);
    }

    public function testSetCustomerThreadStatus(): void
    {
        $customerThreadId = $this->seedCustomerThread('open');

        // An open thread offers the "close" action, a closed one offers "re-open" instead, so
        // the available actions are the read side of the status.
        $this->assertEquals($this->expectedDetails($customerThreadId), $this->getDetails($customerThreadId));

        $this->updateItem(
            '/customer-threads/' . $customerThreadId . '/set-status',
            ['status' => 'closed'],
            ['customer_service_write'],
            Response::HTTP_NO_CONTENT
        );

        $this->assertEquals($this->expectedDetails($customerThreadId, 'closed'), $this->getDetails($customerThreadId));
    }

    public function testSetInvalidStatusIsRejected(): void
    {
        $customerThreadId = $this->seedCustomerThread('open');

        $this->updateItem(
            '/customer-threads/' . $customerThreadId . '/set-status',
            ['status' => 'not-a-status'],
            ['customer_service_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );

        // The rejected update must not have changed the status
        $this->assertEquals($this->expectedDetails($customerThreadId), $this->getDetails($customerThreadId));
    }

    public function testSetBlankStatusIsRejected(): void
    {
        $customerThreadId = $this->seedCustomerThread('open');

        $validationErrors = $this->updateItem(
            '/customer-threads/' . $customerThreadId . '/set-status',
            // An empty array would be sent as an empty body, a JSON syntax error (400)
            ['status' => ''],
            ['customer_service_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );

        $this->assertIsArray($validationErrors);
        $this->assertValidationErrors([
            [
                'propertyPath' => 'status',
                'message' => 'This value should not be blank.',
            ],
        ], $validationErrors);
    }

    public function testReplyToCustomerThread(): void
    {
        $customerThreadId = $this->seedCustomerThread();

        $this->createItem(
            '/customer-threads/' . $customerThreadId . '/messages',
            [
                'replyMessage' => self::REPLY,
                'employeeId' => 1,
            ],
            ['customer_service_write'],
            Response::HTTP_NO_CONTENT
        );

        // The reply is read through the details endpoint, sending it closed the thread
        $details = $this->getDetails($customerThreadId);
        $reply = $details['messages'][1] ?? [];
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $reply['date'] ?? '');
        if (self::isVersionAtLeast('9.2.2')) {
            $this->assertStringEndsWith('.jpg', $reply['employeeImage'] ?? '');
        } else {
            $this->assertNull($reply['employeeImage']);
        }
        $this->assertEquals($this->expectedDetails($customerThreadId, 'closed', $reply), $details);
    }

    public function testInvalidReplyIsRejected(): void
    {
        $customerThreadId = $this->seedCustomerThread();
        $blankMessage = ['propertyPath' => 'replyMessage', 'message' => 'This value should not be blank.'];
        $notPositiveEmployee = ['propertyPath' => 'employeeId', 'message' => 'This value should be positive.'];

        foreach ([
            [['replyMessage' => '', 'employeeId' => 1], $blankMessage],
            [['replyMessage' => "  \n ", 'employeeId' => 1], $blankMessage],
            [['replyMessage' => self::REPLY, 'employeeId' => 0], $notPositiveEmployee],
            [['replyMessage' => self::REPLY, 'employeeId' => -1], $notPositiveEmployee],
        ] as [$payload, $expectedError]) {
            $validationErrors = $this->createItem(
                '/customer-threads/' . $customerThreadId . '/messages',
                $payload,
                ['customer_service_write'],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
            $this->assertIsArray($validationErrors);
            $this->assertValidationErrors([$expectedError], $validationErrors);
        }

        // Nothing was saved
        $this->assertEquals($this->expectedDetails($customerThreadId), $this->getDetails($customerThreadId));
    }

    /**
     * The core checks the thread from PrestaShop 9.2.2 (PrestaShop/PrestaShop#43302), the older ones fail on it.
     */
    public function testReplyToNonExistentCustomerThread(): void
    {
        $this->createItem(
            '/customer-threads/999999/messages',
            ['replyMessage' => self::REPLY, 'employeeId' => 1],
            ['customer_service_write'],
            self::isVersionAtLeast('9.2.2') ? Response::HTTP_NOT_FOUND : Response::HTTP_INTERNAL_SERVER_ERROR
        );
    }

    /**
     * An API client has no logged-in employee, so the reply names the employee it is attributed to.
     */
    public function testReplyWithoutEmployeeIsRejected(): void
    {
        $customerThreadId = $this->seedCustomerThread();

        $validationErrors = $this->createItem(
            '/customer-threads/' . $customerThreadId . '/messages',
            ['replyMessage' => 'A reply without employee.'],
            ['customer_service_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );

        $this->assertIsArray($validationErrors);
        $this->assertValidationErrors([
            [
                'propertyPath' => 'employeeId',
                'message' => 'This value should not be null.',
            ],
        ], $validationErrors);

        // Nothing was saved
        $this->assertEquals($this->expectedDetails($customerThreadId), $this->getDetails($customerThreadId));
    }

    /**
     * Requires PrestaShop/PrestaShop#43302 (9.2.2): the older cores ignore the employee id of the
     * command and save the reply without an author.
     */
    public function testReplyWithUnknownEmployeeIsRejected(): void
    {
        $this->markTestSkippedByMinVersion('9.2.2');

        $customerThreadId = $this->seedCustomerThread();

        $this->createItem(
            '/customer-threads/' . $customerThreadId . '/messages',
            [
                'replyMessage' => 'A reply from an employee who does not exist.',
                'employeeId' => 999999,
            ],
            ['customer_service_write'],
            Response::HTTP_UNPROCESSABLE_ENTITY
        );

        // Nothing was saved
        $this->assertEquals($this->expectedDetails($customerThreadId), $this->getDetails($customerThreadId));
    }

    public function testDeleteCustomerThread(): void
    {
        $customerThreadId = $this->seedCustomerThread();

        $return = $this->deleteItem('/customer-threads/' . $customerThreadId, ['customer_service_write']);
        $this->assertNull($return);

        // The thread is really gone: the details endpoint no longer resolves it
        $this->requestApi(
            'GET',
            '/customer-threads/' . $customerThreadId . '/details',
            null,
            ['customer_service_read'],
            Response::HTTP_NOT_FOUND
        );
    }

    public function testDeleteNonExistentCustomerThread(): void
    {
        $this->deleteItem('/customer-threads/999999', ['customer_service_write'], Response::HTTP_NOT_FOUND);
    }

    public function testBulkDeleteCustomerThreads(): void
    {
        $bulkIds = [$this->seedCustomerThread(), $this->seedCustomerThread()];

        $this->bulkDeleteItems('/customer-threads/bulk-delete', [
            'customerThreadIds' => $bulkIds,
        ], ['customer_service_write']);

        foreach ($bulkIds as $customerThreadId) {
            $this->requestApi(
                'GET',
                '/customer-threads/' . $customerThreadId . '/details',
                null,
                ['customer_service_read'],
                Response::HTTP_NOT_FOUND
            );
        }
    }

    /**
     * The threads are deleted one by one: the first unknown id stops the deletion, the threads
     * listed before it are already gone and the ones after it are kept.
     */
    public function testBulkDeleteStopsAtTheFirstUnknownCustomerThread(): void
    {
        $deletedThreadId = $this->seedCustomerThread();
        $keptThreadId = $this->seedCustomerThread();

        $this->bulkDeleteItems('/customer-threads/bulk-delete', [
            'customerThreadIds' => [$deletedThreadId, 999999, $keptThreadId],
        ], ['customer_service_write'], Response::HTTP_NOT_FOUND);

        $this->requestApi(
            'GET',
            '/customer-threads/' . $deletedThreadId . '/details',
            null,
            ['customer_service_read'],
            Response::HTTP_NOT_FOUND
        );
        $this->assertEquals($this->expectedDetails($keptThreadId), $this->getDetails($keptThreadId));
    }

    public function testInvalidIntegerLists(): void
    {
        $this->assertIntegerListRejected(Request::METHOD_DELETE, '/customer-threads/bulk-delete', 'customerThreadIds', ['customer_service_write']);
    }

    public function testInvalidBulkDeleteIsRejected(): void
    {
        $validationErrors = $this->bulkDeleteItems('/customer-threads/bulk-delete', [
            'customerThreadIds' => [],
        ], ['customer_service_write'], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertIsArray($validationErrors);
        $this->assertValidationErrors([
            [
                'propertyPath' => 'customerThreadIds',
                'message' => 'This value should not be blank.',
            ],
        ], $validationErrors);

        // The validation runs before the command: the valid thread listed first is not deleted
        $customerThreadId = $this->seedCustomerThread();
        $this->bulkDeleteItems('/customer-threads/bulk-delete', [
            'customerThreadIds' => [$customerThreadId, 0],
        ], ['customer_service_write'], Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertEquals($this->expectedDetails($customerThreadId), $this->getDetails($customerThreadId));
    }
}
