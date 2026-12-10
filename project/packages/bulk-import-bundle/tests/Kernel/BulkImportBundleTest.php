<?php

declare(strict_types=1);

namespace Artman\BulkImport\Tests\Kernel;

use Artman\BulkImport\Message\ImportWork;
use Artman\BulkImport\Message\ImportWorkHandler;
use Artman\BulkImport\Test\BulkImportTestKernel;
use Artman\BulkImport\Test\FakeImportTarget;
use Artman\BulkImport\Tests\Fixtures\Collection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The bundle in a real container: the JSON-RPC route, queueing into the configured transport, the worker.
 */
final class BulkImportBundleTest extends TestCase
{
    private const string RPC_URL = '/api/rpc';
    private const string RPC_EN_URL = '/api/rpc?locale=en';

    private Collection $collection;
    private BulkImportTestKernel $kernel;

    protected function setUp(): void
    {
        $this->collection = new Collection();
        $this->collection->photo('2019/sunset.jpg');
        $this->kernel = new BulkImportTestKernel($this->collection->dir);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        $this->collection->remove();
    }

    public function testGatewayQueuesAndWorkerCreatesDraft(): void
    {
        [$status, $body] = $this->rpc(['jsonrpc' => '2.0', 'method' => 'works.import', 'params' => ['photos' => ['2019/sunset.jpg'], 'externalId' => 'e-1'], 'id' => 7]);

        self::assertSame(200, $status);
        self::assertSame(7, $body['id']);
        self::assertSame('queued', $body['result']['status']);
        $sent = $this->transport()->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(ImportWork::class, $message);

        $handler = $this->kernel->getContainer()->get('test.service_container')->get(ImportWorkHandler::class);
        self::assertInstanceOf(ImportWorkHandler::class, $handler);
        $handler($message);

        [, $body] = $this->rpc(['jsonrpc' => '2.0', 'method' => 'works.importStatus', 'params' => ['externalId' => 'e-1'], 'id' => 8]);
        self::assertSame('done', $body['result']['status']);
        self::assertStringStartsWith('https://admin.test/drafts/', $body['result']['draftUrl']);
        $target = $this->kernel->getContainer()->get('test.service_container')->get(FakeImportTarget::class);
        self::assertInstanceOf(FakeImportTarget::class, $target);
        self::assertSame('Sunset', $target->created[0]->title);
    }

    public function testAuthenticationAndTranslatedErrors(): void
    {
        [$status, $body] = $this->rpc(['jsonrpc' => '2.0', 'method' => 'works.import', 'id' => 1], token: 'wrong');
        self::assertSame(401, $status);
        self::assertSame(-32001, $body['error']['code']);

        [, $body] = $this->rpc(['jsonrpc' => '2.0', 'method' => 'works.import', 'params' => ['photos' => ['../etc/passwd']], 'id' => 2], url: self::RPC_EN_URL);
        self::assertSame(-32602, $body['error']['code']);
        self::assertSame('Invalid parameters, see data.violations.', $body['error']['message']);
        self::assertStringContainsString('../etc/passwd', $body['error']['data']['violations']['photos[0]'][0]);

        [, $body] = $this->rpc(['jsonrpc' => '2.0', 'method' => 'works.nope', 'id' => 3]);
        self::assertSame(-32601, $body['error']['code']);
        self::assertStringContainsString('works.nope', $body['error']['message']);
    }

    public function testBatch(): void
    {
        [$status, $body] = $this->rpc([
            ['jsonrpc' => '2.0', 'method' => 'works.import', 'params' => ['photos' => ['2019/sunset.jpg']], 'id' => 'a'],
            ['jsonrpc' => '2.0', 'method' => 'works.import', 'params' => ['photos' => ['2019/sunset.jpg']]],
            'not a request',
        ]);

        self::assertSame(200, $status);
        self::assertCount(2, $body);
        self::assertSame('queued', $body[0]['result']['status']);
        self::assertSame(-32600, $body[1]['error']['code']);
        self::assertCount(2, $this->transport()->getSent());
    }

    /**
     * @param array<mixed> $payload
     *
     * @return array{int, array<mixed>}
     */
    private function rpc(array $payload, string $token = BulkImportTestKernel::TOKEN, string $url = self::RPC_URL): array
    {
        $request = Request::create($url, 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], content: (string) json_encode($payload));
        $response = $this->kernel->handle($request);

        return [$response->getStatusCode(), (array) json_decode((string) $response->getContent(), true)];
    }

    private function transport(): InMemoryTransport
    {
        $transport = $this->kernel->getContainer()->get('test.service_container')->get('messenger.transport.import');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
