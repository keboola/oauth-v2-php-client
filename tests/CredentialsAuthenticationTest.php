<?php

declare(strict_types=1);

namespace Keboola\OAuthV2Api\Tests;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use Keboola\ApiClientBase\Auth\BearerTokenAuthenticator;
use Keboola\OAuthV2Api\Credentials;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use SensitiveParameterValue;
use Throwable;

class CredentialsAuthenticationTest extends TestCase
{
    public function testStorageTokenIsSentInStorageHeader(): void
    {
        $history = [];
        $client = new Credentials(
            'http://example.com/',
            'testToken',
            requestHandler: $this->createHandler($history),
        );
        $client->listCredentials('keboola.ex-test');

        self::assertCount(1, $history);
        /** @var RequestInterface $request */
        $request = $history[0]['request'];
        self::assertSame('testToken', $request->getHeaderLine('X-StorageApi-Token'));
        self::assertFalse($request->hasHeader('Authorization'));
    }

    public function testAuthenticatorReplacesStorageTokenHeader(): void
    {
        $history = [];
        $client = new Credentials(
            'http://example.com/',
            new BearerTokenAuthenticator('testBearer', '123'),
            requestHandler: $this->createHandler($history),
        );
        $client->listCredentials('keboola.ex-test');

        self::assertCount(1, $history);
        /** @var RequestInterface $request */
        $request = $history[0]['request'];
        self::assertSame('Bearer testBearer', $request->getHeaderLine('Authorization'));
        self::assertSame('123', $request->getHeaderLine('X-KBC-ProjectId'));
        self::assertFalse($request->hasHeader('X-StorageApi-Token'));
    }

    public function testRefusedTokenIsNotKeptInTheConstructorFrame(): void
    {
        $ignoreArgs = (string) ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            new Credentials('http://example.com', "refused-token\n");
            self::fail('The token was accepted.');
        } catch (Throwable $e) {
            self::assertInstanceOf(InvalidArgumentException::class, $e);
            $frames = array_values(array_filter(
                $e->getTrace(),
                static fn(array $frame): bool => ($frame['class'] ?? '') === Credentials::class
                    && $frame['function'] === '__construct',
            ));
        } finally {
            ini_set('zend.exception_ignore_args', $ignoreArgs);
        }

        self::assertCount(1, $frames);
        self::assertInstanceOf(SensitiveParameterValue::class, $frames[0]['args'][1] ?? null);
    }

    /**
     * @param array<mixed> $history
     */
    private function createHandler(array &$history): HandlerStack
    {
        $stack = HandlerStack::create(Middleware::history($history)(new MockHandler([new Response(200, [], '[]')])));

        return $stack;
    }
}
