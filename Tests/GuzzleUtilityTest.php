<?php

declare(strict_types=1);

namespace Kanti\ServerTiming\Tests;

use Closure;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Kanti\ServerTiming\Dto\ScriptResult;
use Kanti\ServerTiming\Dto\StopWatch;
use Kanti\ServerTiming\Service\ConfigService;
use Kanti\ServerTiming\Service\RegisterShutdownFunction\RegisterShutdownFunctionNoop;
use Kanti\ServerTiming\Service\SentryServiceInterface;
use Kanti\ServerTiming\Utility\GuzzleUtility;
use Kanti\ServerTiming\Utility\TimingUtility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\Container;
use Throwable;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[CoversClass(GuzzleUtility::class)]
#[UsesClass(TimingUtility::class)]
#[UsesClass(StopWatch::class)]
#[UsesClass(ConfigService::class)]
#[UsesClass(RegisterShutdownFunctionNoop::class)]
final class GuzzleUtilityTest extends TestCase
{
    private TimingUtility $timingUtility;

    private ?TimingUtility $previousTimingUtility;

    protected function setUp(): void
    {
        $this->timingUtility = new TimingUtility(new RegisterShutdownFunctionNoop(), new ConfigService());
        $instanceProperty = new ReflectionProperty(TimingUtility::class, 'instance');
        $this->previousTimingUtility = $instanceProperty->getValue();
        $instanceProperty->setValue(null, $this->timingUtility);

        $container = new Container();
        $container->set(
            SentryServiceInterface::class,
            new class implements SentryServiceInterface {
                public function addSentryTraceHeaders(RequestInterface $request, StopWatch $stopWatch): RequestInterface
                {
                    return $request;
                }

                /**
                 * @param StopWatch[] $stopWatches
                 */
                public function sendSentryTrace(ScriptResult $result, array $stopWatches): ?ResponseInterface
                {
                    return $result->response;
                }
            }
        );
        GeneralUtility::setContainer($container);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(TimingUtility::class, 'instance'))->setValue(null, $this->previousTimingUtility);
        GeneralUtility::purgeInstances();
    }

    #[Test]
    public function requestExceptionWithoutResponseIsPassedThroughUnchanged(): void
    {
        $request = new Request('https://example.com/path', 'GET');
        $exception = new RequestException('HTTP method must be a valid HTTP token.', $request);

        $promise = $this->callHandler($request, Create::rejectionFor($exception));

        try {
            $promise->wait();
            self::fail('Expected the original RequestException to be thrown');
        } catch (Throwable $throwable) {
            self::assertSame($exception, $throwable, 'Unexpected ' . $throwable::class . ': ' . $throwable->getMessage());
        }

        self::assertSame('GET https://example.com/path', $this->getHttpClientStopWatch()->info);
    }

    #[Test]
    public function responseExceptionIsPassedThroughAndStatusCodeIsAddedToInfo(): void
    {
        $request = new Request('https://example.com/missing', 'GET');
        $exception = new ClientException('Client error', $request, new Response('php://temp', 404));

        $promise = $this->callHandler($request, Create::rejectionFor($exception));

        try {
            $promise->wait();
            self::fail('Expected the original ClientException to be thrown');
        } catch (Throwable $throwable) {
            self::assertSame($exception, $throwable, 'Unexpected ' . $throwable::class . ': ' . $throwable->getMessage());
        }

        self::assertSame('GET 404 https://example.com/missing', $this->getHttpClientStopWatch()->info);
    }

    #[Test]
    public function successfulResponseIsReturnedAndStatusCodeIsAddedToInfo(): void
    {
        $request = new Request('https://example.com/ok', 'POST');
        $response = new Response('php://temp', 200);

        $promise = $this->callHandler($request, Create::promiseFor($response));

        self::assertSame($response, $promise->wait());
        self::assertSame('POST 200 https://example.com/ok', $this->getHttpClientStopWatch()->info);
    }

    private function callHandler(RequestInterface $request, PromiseInterface $innerResult): PromiseInterface
    {
        $middleware = GuzzleUtility::getHandler();
        self::assertInstanceOf(Closure::class, $middleware);

        $handler = $middleware(static fn(RequestInterface $request, array $options): PromiseInterface => $innerResult);

        return $handler($request, []);
    }

    private function getHttpClientStopWatch(): StopWatch
    {
        $httpClientStopWatches = array_values(
            array_filter(
                $this->timingUtility->getStopWatches(),
                static fn(StopWatch $stopWatch): bool => $stopWatch->key === 'http.client'
            )
        );
        self::assertCount(1, $httpClientStopWatches);
        self::assertNotNull($httpClientStopWatches[0]->stopTime);
        return $httpClientStopWatches[0];
    }
}
