<?php

namespace App\Support\Products;

use App\Support\ImageDecoding;
use Closure;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;

/**
 * Download an image of a product database (the images of UPCitemdb lie on any shop) and hand it
 * on as jpeg. Only public addresses are fetched: the host is resolved first, addresses in the
 * internal network are refused and the connection goes to the checked address (no second lookup,
 * no proxy), redirects are followed by hand and checked the same way. Only the ports 80 and 443 are
 * used, and the download stops as soon as it grows beyond MAX_BYTES.
 */
class ImageFetcher
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /**
     * Longest side of the jpeg; the browser scales it down like an own photo afterwards.
     */
    private const MAX_SIZE = 2000;

    private const MAX_REDIRECTS = 3;

    /**
     * Largest image decoded (width × height); remote images get less room than own uploads.
     */
    private const MAX_PIXELS = 16_000_000;

    /**
     * Ports a remote image may come from.
     */
    private const PORTS = [80, 443];

    /**
     * @param  (Closure(string): list<string>)|null  $resolver  addresses of a host (tests replace it)
     */
    public function __construct(private readonly UserAgent $userAgent, private readonly ?Closure $resolver = null) {}

    /**
     * The image as jpeg, null if it can not be fetched or is no image.
     */
    public function fetch(string $url): ?string
    {
        for ($redirect = 0; $redirect <= self::MAX_REDIRECTS; $redirect++) {
            $target = $this->checkedTarget($url);
            if ($target === null) {
                return null;
            }
            // the request names the host exactly as it was checked and pinned
            $url = (string) (new Uri($url))->withHost($target['host']);

            try {
                $response = Http::timeout(10)->withUserAgent($this->userAgent->generic())
                    ->withOptions([
                        'allow_redirects' => false,
                        // a proxy of the environment would connect on its own and skip the pinned address
                        'proxy' => '',
                        // connect to the checked address, not to a second answer of the DNS
                        'curl' => [CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:".(str_contains($target['ip'], ':') ? "[{$target['ip']}]" : $target['ip'])]],
                        'on_headers' => function ($response): void {
                            if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BYTES) {
                                throw new \RuntimeException('Bild zu groß.');
                            }
                        },
                        // a body without Content-Length (chunked) is stopped while it arrives
                        'progress' => fn (int $total, int $received): bool => $received > self::MAX_BYTES,
                    ])->get($url);
            } catch (\Throwable) {
                // not reachable, too big, refused: the image is left out
                return null;
            }

            if ($response->redirect() && ($location = $response->header('Location')) !== '') {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));

                continue;
            }
            if (! $response->successful() || strlen($response->body()) > self::MAX_BYTES) {
                return null;
            }

            return ImageDecoding::process($response->body(), fn (\GdImage $image) => $this->jpeg($image), self::MAX_PIXELS);
        }

        return null;
    }

    /**
     * Host, port and a public address of the url, null for anything else (other scheme or port,
     * an address in the internal network).
     *
     * @return array{host: string, port: int, ip: string}|null
     */
    private function checkedTarget(string $url): ?array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = rtrim(strtolower($parts['host'] ?? ''), '.');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! in_array($port, self::PORTS, true)) {
            return null;
        }

        $addresses = [];
        foreach ($this->resolver ? ($this->resolver)(trim($host, '[]')) : $this->resolve(trim($host, '[]')) as $ip) {
            $address = self::publicAddress($ip);
            if ($address === null) {
                return null;
            }
            $addresses[] = $address;
        }

        return $addresses ? ['host' => $host, 'port' => $port, 'ip' => $addresses[0]] : null;
    }

    /**
     * The address in the form to connect to if it lies in the public internet, null otherwise. An
     * IPv4 address inside IPv6 (::ffff:a.b.c.d, ::a.b.c.d) is checked and used as IPv4; addresses
     * that lead to IPv4 behind a gateway (NAT64, 6to4) are refused, as is multicast.
     */
    private static function publicAddress(string $ip): ?string
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return null;
        }
        if (strlen($packed) === 16) {
            $prefix = substr($packed, 0, 12);
            if ($prefix === str_repeat("\0", 10)."\xff\xff" || ($prefix === str_repeat("\0", 12) && substr($packed, 12, 2) !== "\0\0")) {
                return self::publicAddress((string) inet_ntop(substr($packed, 12)));
            }
            // 64:ff9b::/96 and 64:ff9b:1::/48 (NAT64), 2002::/16 (6to4), ff00::/8 (multicast)
            if (str_starts_with($packed, "\x00\x64\xff\x9b") || str_starts_with($packed, "\x20\x02") || $packed[0] === "\xff") {
                return null;
            }
        } elseif ((ord($packed[0]) & 0xF0) === 0xE0) {
            // 224.0.0.0/4 (multicast)
            return null;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false ? null : (string) inet_ntop($packed);
    }

    /**
     * IPv4 and IPv6 addresses of a host.
     *
     * @return list<string>
     */
    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records)));
    }

    /**
     * Scale down to MAX_SIZE and encode as jpeg on white (no transparency in jpeg).
     */
    private function jpeg(\GdImage $source): ?string
    {
        $scale = min(1, self::MAX_SIZE / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $target = imagecreatetruecolor($width, $height);
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($target, null, 85);

        return ob_get_clean() ?: null;
    }
}
