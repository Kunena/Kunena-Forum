<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Libraries\Kunena\Html;

use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaMap;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The addresses of OpenStreetMap for the maps of the forum (the provider setting needs Joomla and is not tested here).
 */
final class KunenaMapTest extends UnitTestCase
{
    public function testThePageHasTheMarkerAndTheZoom(): void
    {
        $url = KunenaMap::osmPageUrl(52.373, 4.892, 12);

        $this->assertSame('https://www.openstreetmap.org/?mlat=52.373&mlon=4.892#map=12/52.373/4.892', $url);
    }

    public function testTheZoomOfThePageStaysBetweenOneAndEighteen(): void
    {
        $this->assertStringContainsString('#map=18/', KunenaMap::osmPageUrl(1.0, 2.0, 99));
        $this->assertStringContainsString('#map=1/', KunenaMap::osmPageUrl(1.0, 2.0, -5));
    }

    public function testTheEmbeddedMapHasTheMarker(): void
    {
        $url = KunenaMap::osmEmbedUrl(52.373, 4.892, 10);

        $this->assertStringStartsWith('https://www.openstreetmap.org/export/embed.html?bbox=', $url);
        $this->assertStringContainsString('&layer=mapnik&marker=52.373,4.892', $url);
    }

    public function testTheMarkerIsInTheMiddleOfTheBox(): void
    {
        parse_str((string) parse_url(KunenaMap::osmEmbedUrl(10.0, 20.0, 8), PHP_URL_QUERY), $query);

        [$west, $south, $east, $north] = array_map(floatval(...), explode(',', $query['bbox']));

        $this->assertEqualsWithDelta(20.0, ($west + $east) / 2, 0.00001);
        $this->assertEqualsWithDelta(10.0, ($south + $north) / 2, 0.00001);
        $this->assertGreaterThan($west, $east);
        $this->assertGreaterThan($south, $north);
    }

    public function testAHigherZoomMakesASmallerBox(): void
    {
        $width = static function (string $url): float {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            [$west, , $east] = array_map(floatval(...), explode(',', $query['bbox']));

            return $east - $west;
        };

        $this->assertGreaterThan($width(KunenaMap::osmEmbedUrl(0.0, 0.0, 14)), $width(KunenaMap::osmEmbedUrl(0.0, 0.0, 6)));
    }

    public function testTheZoomOfTheEmbeddedMapIsLimited(): void
    {
        $this->assertSame(KunenaMap::osmEmbedUrl(5.0, 5.0, 18), KunenaMap::osmEmbedUrl(5.0, 5.0, 99));
        $this->assertSame(KunenaMap::osmEmbedUrl(5.0, 5.0, 1), KunenaMap::osmEmbedUrl(5.0, 5.0, -3));
    }

    public function testTheNumbersHaveNoTrailingZeros(): void
    {
        $this->assertStringContainsString('marker=10,20', KunenaMap::osmEmbedUrl(10.0, 20.0, 10));
    }

    public function testFoundCoordinatesAreKept(): void
    {
        $this->assertTrue(KunenaMap::answersFromCache(['coords' => [52.37, 4.89], 'time' => 1], 2_000_000_000));
    }

    public function testAnAddressWhichWasNotFoundIsKeptForAWeek(): void
    {
        $now = 2_000_000_000;

        $this->assertTrue(KunenaMap::answersFromCache(['coords' => null, 'time' => $now - 6 * 86400], $now));
        $this->assertFalse(KunenaMap::answersFromCache(['coords' => null, 'time' => $now - 8 * 86400], $now));
    }

    /**
     * A service which did not answer is kept for a few minutes: a page with the map waited for it (up to the timeout) at every
     * view, and with an hour one slow answer hid the map for too long.
     */
    public function testAServiceWhichDidNotAnswerIsKeptForAFewMinutes(): void
    {
        $now = 2_000_000_000;

        $this->assertTrue(KunenaMap::answersFromCache(['coords' => null, 'time' => $now - 240, 'failed' => true], $now));
        $this->assertFalse(KunenaMap::answersFromCache(['coords' => null, 'time' => $now - 360, 'failed' => true], $now));
    }

    /**
     * The reason was dropped: nobody could see why a message had a link instead of the map. The other maps of the page do not
     * wait for the same service, and the address (the home of a member) is not in the log.
     */
    public function testAServiceWhichDoesNotAnswerIsLoggedAndAskedOnce(): void
    {
        $this->requireJoomla();

        // A port of this computer where nothing listens.
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $url    = 'http://' . stream_socket_get_name($server, false) . '/search';
        fclose($server);

        $entries = [];

        Log::addLogger(
            ['logger' => 'callback', 'callback' => static function (LogEntry $entry) use (&$entries): void {
                $entries[] = $entry->message;
            }],
            Log::ERROR,
            ['kunena'],
        );

        $this->withService($url, function (): void {
            $this->assertNull(KunenaMap::geocode('Secret Street 1 ' . uniqid()));
            $this->assertNull(KunenaMap::geocode('Secret Street 2 ' . uniqid()));
        });

        $this->assertCount(1, $entries);
        $this->assertStringContainsString('the search service for the addresses of the maps did not answer: ', $entries[0]);
        $this->assertStringNotContainsString('Secret', $entries[0]);
    }

    /**
     * The request had the e-mail address of the forum: the public service refused it because of the address (403).
     */
    public function testTheServiceGetsTheNameOfTheForumButNotItsEmailAddress(): void
    {
        $this->requireJoomla();

        // A service for one request in another process: it answers with coordinates and prints the request it got.
        $code = '$s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), "\n"; $c = stream_socket_accept($s, 10);'
            . ' $r = ""; while (($l = fgets($c)) !== false && trim($l) !== "") { $r .= $l; } $b = json_encode([["lat" => "1.5", "lon" => "2.5"]]);'
            . ' fwrite($c, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: " . strlen($b) . "\r\nConnection: close\r\n\r\n" . $b);'
            . ' fclose($c); echo $r;';

        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes);
        $url     = 'http://' . trim((string) fgets($pipes[1])) . '/search';

        $this->withService($url, function (): void {
            $this->assertSame([1.5, 2.5], KunenaMap::geocode('Amsterdam ' . uniqid()));
        });

        $request = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        $this->assertMatchesRegularExpression('/^User-Agent: Kunena Forum \(http/mi', $request);
        $this->assertStringNotContainsString('forum@kunena.invalid', $request);
    }

    public function testARowWithoutCoordinatesIsNoAnswer(): void
    {
        $this->assertFalse(KunenaMap::answersFromCache(['time' => 2_000_000_000], 2_000_000_000));
    }

    /**
     * Run a test with the address of a search service in the configuration, and put everything back.
     */
    private function withService(string $url, callable $test): void
    {
        $instance      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $lookups       = new ReflectionProperty(KunenaMap::class, 'lookups');
        $savedInstance = $instance->getValue();
        $savedLookups  = $lookups->getValue();
        $savedServer   = $_SERVER;

        try {
            $_SERVER['HTTP_HOST'] = 'localhost';
            $instance->setValue(null, self::bare(KunenaConfig::class, ['config' => ['geocoderUrl' => $url, 'email' => 'forum@kunena.invalid']]));
            $lookups->setValue(null, 0);
            $test();
        } finally {
            $instance->setValue(null, $savedInstance);
            $lookups->setValue(null, $savedLookups);
            $_SERVER = $savedServer;
        }
    }
}
