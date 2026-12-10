<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Support\ImportCollectionTrait;
use App\Tests\Support\TestImageFactory;
use Artman\BulkImport\Message\ImportWork;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The JSON-RPC 2.0 import gateway: authentication, protocol errors, batches, works.import / works.importStatus.
 */
final class JsonRpcTest extends WebTestCase
{
    use ImportCollectionTrait;

    private const string RPC_URL = '/api/rpc';
    private const string RPC_EN_URL = '/api/rpc?locale=en';
    private const string TOKEN = 'test-import-token';

    private KernelBrowser $client;
    private TestImageFactory $images;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->images = new TestImageFactory(sys_get_temp_dir().'/artman-test-images');
        self::addToCollection($this->images->jpeg(), '2019/sunset.jpg');
    }

    protected function tearDown(): void
    {
        $this->images->cleanup();
        self::purgeCollection();
        parent::tearDown();
    }

    public function testRequiresToken(): void
    {
        $this->client->request('POST', self::RPC_URL, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer wrong'], content: '{}');

        self::assertResponseStatusCodeSame(401);
        self::assertSame(-32001, $this->json()['error']['code']);
    }

    public function testImportQueuesWorkAndStatusIsAvailable(): void
    {
        $response = $this->call('works.import', ['photos' => ['2019/sunset.jpg'], 'description' => 'Захід сонця', 'tags' => ['олія'], 'externalId' => 'ext-1']);

        self::assertSame('2.0', $response['jsonrpc']);
        self::assertSame(1, $response['id']);
        self::assertSame('queued', $response['result']['status']);
        self::assertFalse($response['result']['existing']);
        self::assertCount(1, self::transport()->getSent());
        self::assertInstanceOf(ImportWork::class, self::transport()->getSent()[0]->getMessage());

        $byJob = $this->call('works.importStatus', ['jobId' => $response['result']['jobId']]);
        $byExternal = $this->call('works.importStatus', ['externalId' => 'ext-1']);
        self::assertSame($response['result']['jobId'], $byJob['result']['jobId']);
        self::assertSame($response['result']['jobId'], $byExternal['result']['jobId']);

        $again = $this->call('works.import', ['photos' => ['2019/sunset.jpg'], 'externalId' => 'ext-1']);
        self::assertTrue($again['result']['existing']);
        self::assertSame($response['result']['jobId'], $again['result']['jobId']);
    }

    public function testInvalidParamsAreDescribedPerField(): void
    {
        $response = $this->call('works.import', ['photos' => ['missing.jpg', '../../.env'], 'date' => 'вчора'], url: self::RPC_EN_URL);

        self::assertSame(-32602, $response['error']['code']);
        self::assertSame('Invalid parameters, see data.violations.', $response['error']['message']);
        self::assertArrayHasKey('date', $response['error']['data']['violations']);

        $response = $this->call('works.import', ['photos' => ['missing.jpg']]);
        self::assertStringContainsString('missing.jpg', $response['error']['data']['violations']['photos[0]'][0]);

        $response = $this->call('works.import', ['photos' => '2019/sunset.jpg']);
        self::assertSame(-32602, $response['error']['code']);
    }

    public function testProtocolErrors(): void
    {
        $this->post('{not json');
        self::assertSame(-32700, $this->json()['error']['code']);

        $this->post('{"jsonrpc": "1.0", "method": "works.import", "id": 5}');
        self::assertSame(-32600, $this->json()['error']['code']);
        self::assertSame(5, $this->json()['id']);

        self::assertSame(-32601, $this->call('works.delete', [])['error']['code']);
        self::assertSame(-32004, $this->call('works.importStatus', ['jobId' => '01890000-0000-7000-8000-000000000000'])['error']['code']);
        self::assertSame(-32602, $this->call('works.importStatus', [])['error']['code']);
    }

    public function testBatchWithNotification(): void
    {
        $this->post((string) json_encode([
            ['jsonrpc' => '2.0', 'method' => 'works.import', 'params' => ['photos' => ['2019/sunset.jpg']], 'id' => 'a'],
            ['jsonrpc' => '2.0', 'method' => 'works.unknown', 'id' => 'b'],
            ['jsonrpc' => '2.0', 'method' => 'works.import', 'params' => ['photos' => ['2019/sunset.jpg']]], // notification
        ]));

        $responses = $this->json();
        self::assertCount(2, $responses, 'no response for the notification');
        self::assertSame('a', $responses[0]['id']);
        self::assertSame('queued', $responses[0]['result']['status']);
        self::assertSame(-32601, $responses[1]['error']['code']);
        self::assertCount(2, self::transport()->getSent(), 'the notification is executed too');

        $this->post((string) json_encode([['jsonrpc' => '2.0', 'method' => 'works.import', 'params' => ['photos' => ['2019/sunset.jpg']]]]));
        self::assertResponseStatusCodeSame(204);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function call(string $method, array $params, string $url = self::RPC_URL): array
    {
        $this->post((string) json_encode(['jsonrpc' => '2.0', 'method' => $method, 'params' => $params, 'id' => 1]), $url);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    private function post(string $body, string $url = self::RPC_URL): void
    {
        $this->client->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN], content: $body);
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        return (array) json_decode((string) $this->client->getResponse()->getContent(), true, 64, \JSON_THROW_ON_ERROR);
    }

    private static function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.import');
        \assert($transport instanceof InMemoryTransport);

        return $transport;
    }
}
