<?php

namespace Tests\Feature\Inventory;

use App\Support\Products\ImageFetcher;
use App\Support\Products\OpenFacts;
use App\Support\Products\UpcItemDb;
use App\Support\Products\UserAgent;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Download of product images: only public addresses on the ports 80 and 443, redirects checked
 * the same way, no proxy, size limit while the body arrives, no contact in the user agent. The
 * bodies are no images, so the tests need no GD.
 */
class ImageFetcherTest extends TestCase
{
    private const PUBLIC_IP = '93.184.216.34';

    public function test_addresses_outside_the_public_internet_are_refused(): void
    {
        Http::fake();

        foreach ([
            '::ffff:127.0.0.1', '::ffff:a9fe:a9fe', '::127.0.0.1', '100.64.0.1', '192.0.0.8', '198.18.0.1',
            '64:ff9b::a9fe:a9fe', '2002:7f00:1::1', '224.0.0.1', 'ff02::1', '169.254.169.254', 'fd00::1', '::1',
        ] as $ip) {
            $this->assertNull($this->fetcher(fn () => [$ip])->fetch('https://shop.example/a.jpg'), $ip);
        }
        // one internal address among public ones is enough
        $this->assertNull($this->fetcher(fn () => [self::PUBLIC_IP, '10.0.0.5'])->fetch('https://shop.example/a.jpg'));

        Http::assertNothingSent();
    }

    public function test_an_ipv4_address_inside_ipv6_is_used_as_ipv4(): void
    {
        $options = $this->fakeImageHost();

        $this->fetcher(fn () => ['::ffff:'.self::PUBLIC_IP])->fetch('https://shop.example/a.jpg');

        Http::assertSentCount(1);
        $this->assertSame(['shop.example:443:'.self::PUBLIC_IP], $options->value['curl'][CURLOPT_RESOLVE]);
    }

    public function test_other_ports_and_schemes_are_refused(): void
    {
        Http::fake();

        $fetcher = $this->fetcher(fn () => [self::PUBLIC_IP]);
        $this->assertNull($fetcher->fetch('https://shop.example:8443/a.jpg'));
        $this->assertNull($fetcher->fetch('http://shop.example:22/a.jpg'));
        $this->assertNull($fetcher->fetch('ftp://shop.example/a.jpg'));

        Http::assertNothingSent();
    }

    public function test_a_redirect_to_the_internal_network_is_refused(): void
    {
        Http::fake([
            'shop.example/*' => Http::response('', 302, ['Location' => 'http://intern.example/secret']),
            '*' => Http::response('geheim'),
        ]);
        $fetcher = $this->fetcher(fn (string $host) => $host === 'shop.example' ? [self::PUBLIC_IP] : ['10.0.0.5']);

        $this->assertNull($fetcher->fetch('https://shop.example/a.jpg'));

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'intern.example'));
    }

    public function test_the_request_is_pinned_without_proxy_and_stops_at_the_size_limit(): void
    {
        $options = $this->fakeImageHost(str_repeat('x', ImageFetcher::MAX_BYTES + 1));

        // chunked: no Content-Length, the body is too big
        $this->assertNull($this->fetcher(fn () => [self::PUBLIC_IP])->fetch('https://SHOP.Example./a.jpg'));

        $this->assertSame('', $options->value['proxy']);
        $this->assertSame(['shop.example:443:'.self::PUBLIC_IP], $options->value['curl'][CURLOPT_RESOLVE]);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://shop.example/a.jpg');
        // the download is aborted while it arrives, not after
        $this->assertFalse(($options->value['progress'])(0, 1000, 0, 0));
        $this->assertTrue(($options->value['progress'])(0, ImageFetcher::MAX_BYTES + 1, 0, 0));
    }

    public function test_image_hosts_and_upcitemdb_get_no_contact_but_open_food_facts_does(): void
    {
        config(['app.url' => 'https://stocks.intern.example']);
        app(Settings::class)->set(['legal.contact_email' => 'admin@intern.example']);
        $this->fakeImageHost();

        $this->fetcher(fn () => [self::PUBLIC_IP])->fetch('https://shop.example/a.jpg');

        (new UpcItemDb(app(UserAgent::class)))->find('4006381333931');
        (new OpenFacts(app(UserAgent::class), 'world.openfoodfacts.org', 'Open Food Facts'))->find('4006381333931');

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'shop.example') && $request->header('User-Agent') === [UserAgent::GENERIC]);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'upcitemdb.com') && $request->header('User-Agent') === [UserAgent::GENERIC]);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'openfoodfacts.org')
            && str_contains($request->header('User-Agent')[0], 'admin@intern.example')
            && str_contains($request->header('User-Agent')[0], 'https://stocks.intern.example'));
    }

    private function fetcher(\Closure $resolver): ImageFetcher
    {
        return new ImageFetcher(app(UserAgent::class), $resolver);
    }

    /**
     * Fake every host with the body; the options of the last request end up in the returned box.
     */
    private function fakeImageHost(string $body = 'kein Bild'): \stdClass
    {
        $options = new \stdClass;
        $options->value = [];
        Http::fake(function (Request $request, array $requestOptions) use ($options, $body) {
            $options->value = $requestOptions;

            return Http::response($body);
        });

        return $options;
    }
}
