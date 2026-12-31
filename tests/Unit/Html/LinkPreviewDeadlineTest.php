<?php

/**
 * Kunena Component
 *
 * Regression test: a page of another site is read for at most the time of the fetch. The timeout of file_get_contents() is the wait
 * for one part: a site which sent a byte or a header now and then held the request (and its PHP process) for minutes, for any visitor
 * of a topic with a new link.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\Html;

use Kunena\Forum\Libraries\Html\KunenaLinkPreview;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class LinkPreviewDeadlineTest extends TestCase
{
    /** The server of the test, and its script. */
    private mixed $server = null;

    private string $script = '';

    private int $port = 0;

    protected function setUp(): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);

        if (!class_exists(\Joomla\CMS\Uri\Uri::class)) {
            eval('namespace Joomla\CMS\Uri; class Uri { public static function root() { return "https://myforum.org/"; } }');
        }

        require_once __DIR__ . '/../../../src/libraries/kunena/src/Html/KunenaLinkPreview.php';

        // Each path another answer: "drip" is a byte and "headers" is a header every 0.3 seconds, 20 times (6 seconds in all).
        $this->script = tempnam(sys_get_temp_dir(), 'kpreview');
        file_put_contents($this->script, <<<'SERVER'
<?php
$s = stream_socket_server('tcp://127.0.0.1:0');
echo parse_url('tcp://' . stream_socket_get_name($s, false), PHP_URL_PORT), "\n";
while ($c = @stream_socket_accept($s, 20)) {
    $path = explode(' ', (string) fgets($c))[1] ?? '';
    while (trim((string) fgets($c)) !== '') {
    }
    if ($path === '/headers') {
        fwrite($c, "HTTP/1.1 200 OK\r\n");
        for ($i = 0; $i < 20 && @fwrite($c, "X-$i: a\r\n"); $i++) {
            usleep(300000);
        }
        @fwrite($c, "\r\nx");
    } elseif ($path === '/drip') {
        fwrite($c, "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\n\r\n");
        for ($i = 0; $i < 20 && @fwrite($c, 'x'); $i++) {
            usleep(300000);
        }
    } elseif ($path === '/pieces') {
        fwrite($c, "HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n7\r\n<title>\r\nd\r\nTitle</title>\r\n0\r\n\r\n");
    } elseif ($path === '/picture') {
        fwrite($c, "HTTP/1.1 200 OK\r\nContent-Type: image/png\r\n\r\nPNG");
    } else {
        fwrite($c, "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\n\r\n" . str_repeat('y', 100000));
    }
    fclose($c);
}
SERVER);

        $this->server = proc_open([PHP_BINARY, $this->script], [['pipe', 'r'], ['pipe', 'w'], ['file', $this->script . '.log', 'w']], $pipes);
        $this->port   = (int) fgets($pipes[1]);
    }

    protected function tearDown(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);
        array_map(unlink(...), [$this->script, $this->script . '.log']);
    }

    /** The page as fetchPage() reads it; the address of this computer is refused before, so the reader is asked itself. */
    private function read(string $path): ?array
    {
        $plan = ['url' => 'http://127.0.0.1:' . $this->port . $path, 'host' => 'example.org', 'host_header' => 'example.org', 'ip' => '127.0.0.1', 'scheme' => 'http'];

        return (new \ReflectionMethod(KunenaLinkPreview::class, 'read'))->invoke(null, $plan, 'Test', 1);
    }

    public function testAPageIsReadWhole(): void
    {
        $this->assertSame(['HTTP/1.1 200 OK', 'Content-Type: text/html'], $this->read('/page')[0]);
        $this->assertSame(str_repeat('y', 100000), $this->read('/page')[1]);
    }

    public function testAPageInPiecesIsReadWhole(): void
    {
        $this->assertSame('<title>Title</title>', $this->read('/pieces')[1]);
    }

    public function testASlowPageIsReadForAtMostTheTimeOfTheFetch(): void
    {
        $start = microtime(true);

        $this->assertStringStartsWith('x', $this->read('/drip')[1], 'What came in time is read.');
        $this->assertLessThan(3, microtime(true) - $start, 'The fetch ends with its time.');
    }

    public function testSlowHeadersAreReadForAtMostTheTimeOfTheFetch(): void
    {
        $start = microtime(true);

        $this->assertNull($this->read('/headers'));
        $this->assertLessThan(3, microtime(true) - $start, 'The fetch ends with its time.');
    }
}
