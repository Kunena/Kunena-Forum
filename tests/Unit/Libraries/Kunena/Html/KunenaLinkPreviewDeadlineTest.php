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

use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Tools\KunenaBrokenLinks;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * A page of another site is read for at most the time of the fetch, not only while each part of it comes in time: the timeout of
 * the context is the wait for one part, and a server which sent a byte now and then held the request (and its PHP process) for
 * minutes, for any visitor of a topic with a new link.
 */
final class KunenaLinkPreviewDeadlineTest extends UnitTestCase
{
    /**
     * The server of the test (the built-in server of PHP) and its folder.
     */
    private mixed $server = null;

    private string $folder = '';

    private mixed $root = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(Uri::class)) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $socket = @stream_socket_client('tcp://127.0.0.1:8080', $errno, $error, 0.2);

        if ($socket) {
            fclose($socket);
            $this->markTestSkipped('The port 8080 is in use.');
        }

        // A page which sends one byte every 0.3 seconds, 20 times (6 seconds in all).
        $this->folder = sys_get_temp_dir() . '/kd-preview-test-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        file_put_contents($this->folder . '/drip.php', '<?php header("Content-Type: text/html"); while (ob_get_level()) { ob_end_flush(); } '
            . 'for ($i = 0; $i < 20; $i++) { echo "x"; flush(); usleep(300000); }');
        // The answers which are no page: their title ("301 Moved Permanently") is not the one of the page.
        file_put_contents($this->folder . '/status.php', '<?php http_response_code((int) $_GET["code"]); header("Content-Type: text/html"); '
            . 'echo "<html><head><title>The title</title></head></html>";');
        file_put_contents($this->folder . '/page.html', '<html><head><title>A page</title></head><body>' . str_repeat('y', 100000) . '</body></html>');

        $this->server = proc_open([PHP_BINARY, '-S', '127.0.0.1:8080', '-t', $this->folder], [['pipe', 'r'], ['file', $this->folder . '/log', 'w'], ['file', $this->folder . '/log2', 'w']], $pipes);

        for ($n = 0; $n < 50 && !($socket = @stream_socket_client('tcp://127.0.0.1:8080', $errno, $error, 0.1)); $n++) {
            usleep(100000);
        }

        if (!$socket) {
            $this->markTestSkipped('The server of the test did not start.');
        }

        fclose($socket);

        $this->root = (new ReflectionProperty(Uri::class, 'root'))->getValue();
        (new ReflectionProperty(Uri::class, 'root'))->setValue(null, ['prefix' => 'https://myforum.org', 'path' => '']);
    }

    protected function tearDown(): void
    {
        if (\is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        if ($this->root !== null) {
            (new ReflectionProperty(Uri::class, 'root'))->setValue(null, $this->root);
        }

        if ($this->folder !== '' && is_dir($this->folder)) {
            array_map(unlink(...), glob($this->folder . '/*') ?: []);
            rmdir($this->folder);
        }

        parent::tearDown();
    }

    public function testAPageIsReadWhole(): void
    {
        $this->assertSame(file_get_contents($this->folder . '/page.html'), LocalLinkPreview::fetchPage('http://127.0.0.1:8080/page.html', 2));
    }

    public static function statuses(): array
    {
        return [
            'a page'                 => [200, true],
            'moved for ever'         => [301, false],
            'moved'                  => [302, false],
            'no access'              => [403, false],
            'not found'              => [404, false],
            'an error of the server' => [500, false],
            'a site under repair'    => [503, false],
        ];
    }

    #[DataProvider('statuses')]
    public function testARedirectAndAnErrorAreNoPage(int $status, bool $page): void
    {
        $html = LocalLinkPreview::fetchPage('http://127.0.0.1:8080/status.php?code=' . $status, 2);

        $this->assertSame($page ? '<html><head><title>The title</title></head></html>' : null, $html);
    }

    /**
     * The browsers read iso-8859-1 as windows-1252, which many old pages are: the quotes and the euro sign were control characters.
     */
    public function testAnOldWesternPageKeepsItsQuotesAndItsEuro(): void
    {
        file_put_contents($this->folder . '/old.php', '<?php header("Content-Type: text/html; charset=ISO-8859-1"); echo "<title>\x93Caf\xe9\x94 5 \x80</title>";');

        $this->assertSame('<title>“Café” 5 €</title>', LocalLinkPreview::fetchPage('http://127.0.0.1:8080/old.php', 2));
    }

    public function testASlowPageIsReadForAtMostTheTimeOfTheFetch(): void
    {
        $start = microtime(true);
        $html  = LocalLinkPreview::fetchPage('http://127.0.0.1:8080/drip.php', 1);

        $this->assertLessThan(3, microtime(true) - $start, 'The fetch ends with its time.');
        $this->assertStringStartsWith('x', (string) $html, 'What came in time is read.');
    }

    /**
     * A page which comes in pieces is read without the sizes of the pieces.
     */
    public function testAPageInPiecesIsReadWhole(): void
    {
        file_put_contents($this->folder . '/pieces.php', '<?php header("Transfer-Encoding: chunked"); echo "7\r\n<title>\r\n", "d\r\nTitle</title>\r\n", "0\r\n\r\n";');

        $this->assertSame('<title>Title</title>', LocalLinkPreview::fetchPage('http://127.0.0.1:8080/pieces.php', 2));
    }

    /**
     * A server which sends a header now and then held the request of the visitor: the time counted after the last header only.
     */
    public function testSlowHeadersAreReadForAtMostTheTimeOfTheFetch(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);

        // One header every 0.3 seconds, 20 times (6 seconds in all), to each who asks.
        file_put_contents($this->folder . '/slow.php', '<?php $s = stream_socket_server("tcp://127.0.0.1:8080"); touch(__DIR__ . "/ready"); '
            . 'while ($c = stream_socket_accept($s, 20)) { fwrite($c, "HTTP/1.1 200 OK\r\n"); '
            . 'for ($i = 0; $i < 20 && @fwrite($c, "X-$i: a\r\n"); $i++) { usleep(300000); } @fwrite($c, "\r\nx"); fclose($c); }');
        $this->server = proc_open([PHP_BINARY, $this->folder . '/slow.php'], [['pipe', 'r'], ['file', $this->folder . '/log', 'w'], ['file', $this->folder . '/log2', 'w']], $pipes);

        for ($n = 0; $n < 50 && !is_file($this->folder . '/ready'); $n++) {
            usleep(100000);
        }

        $start = microtime(true);

        $this->assertNull(LocalLinkPreview::fetchPage('http://127.0.0.1:8080/', 1));
        $this->assertLessThan(3, microtime(true) - $start, 'The fetch ends with its time.');
    }

    /**
     * The tool "Broken links in posts" reads only the status, also of a page which is moved or gone.
     */
    public function testTheCheckOfTheLinksReadsTheStatus(): void
    {
        $links = new class () extends KunenaBrokenLinks {
            protected static function isPublicAddress(string $ip): bool
            {
                return true;
            }
        };

        foreach (array_column(self::statuses(), 0) as $status) {
            $this->assertSame($status, $links::status('http://127.0.0.1:8080/status.php?code=' . $status, 2));
        }
    }
}
