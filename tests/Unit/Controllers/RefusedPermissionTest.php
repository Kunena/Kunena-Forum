<?php

/**
 * Kunena Component
 *
 * Regression test: isAuthorised() only answers yes or no, it never throws. Many tasks called it as a statement inside a
 * try block and went on when the answer was no, so every refusal was ignored. A check which has to stop the task is
 * tryAuthorise(), and its catch block has to leave the task.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\Controllers;

use PHPUnit\Framework\TestCase;

class RefusedPermissionTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src';

    /**
     * @return  array<string, string>  The code of the PHP files, by their path.
     */
    private static function sources(): array
    {
        $sources = [];
        $files   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if ($file->getExtension() === 'php' && !str_contains($path, '/External/')) {
                $sources[substr($path, strpos($path, '/src/') + 1)] = file_get_contents($path);
            }
        }

        return $sources;
    }

    public function testARefusalLeavesTheTask(): void
    {
        $goesOn  = [];
        $checked = 0;

        foreach (self::sources() as $path => $source) {
            if (!str_starts_with($path, 'src/site/src/Controllers/') && !str_starts_with($path, 'src/admin/src/Controller/')) {
                continue;
            }

            // A try block with nothing but the check: the work comes after the catch block, which therefore has to stop.
            preg_match_all(
                '/try \{\s*(\$[\w>()-]+->(?:is|try)Authorised?\([^;]*\);)\s*\} catch \(\\\\?Exception \$\w+\) \{(.*?)\n\s*\}/s',
                $source,
                $found,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE
            );

            foreach ($found as $match) {
                $checked++;

                if (preg_match('/\b(return|continue|throw)\b/', $match[2][0]) !== 1) {
                    $goesOn[] = $path . ':' . (substr_count($source, "\n", 0, $match[1][1]) + 1) . ' ' . $match[1][0];
                }
            }
        }

        $this->assertGreaterThan(20, $checked);
        $this->assertSame([], $goesOn, "The task goes on after the refusal:\n" . implode("\n", $goesOn));
    }

    public function testACategoryKeepsTheReasonOfARefusal(): void
    {
        $category = file_get_contents(self::SRC . '/libraries/kunena/src/Forum/Category/KunenaCategory.php');

        // A new exception of the same class has no message and no code.
        $this->assertStringNotContainsString('throw new $exception()', $category);
    }

    public function testAGuestKeepsTheUploadsOfTheOwnSession(): void
    {
        $topic   = file_get_contents(self::SRC . '/site/src/Controllers/TopicController.php');
        $message = file_get_contents(self::SRC . '/libraries/kunena/src/Forum/Message/KunenaMessage.php');

        $this->assertStringContainsString("setUserState('com_kunena.guest_uploads', \$guestUploads)", $topic);
        $this->assertStringContainsString("getUserState('com_kunena.guest_uploads', [])", $message);
        $this->assertStringContainsString('!$attachment->mesid && \in_array((int) $attachment->id, $guestUploads, true)', $message);
    }

    public function testPrivateAttachmentsOfTheRequestAreFiltered(): void
    {
        $topic = file_get_contents(self::SRC . '/site/src/Controllers/TopicController.php');

        // Posting and editing a private message both take the ids from the request.
        $this->assertSame(2, substr_count($topic, '= $this->filterPrivateAttachmentIds('));
        $this->assertStringNotContainsString("= explode(',', \$attachIds[0])", $topic);
    }

    public function testTheValuesOfACategoryAreProperties(): void
    {
        // KunenaCategory has no get() and set(): saving the order and publishing a category ended with an error.
        foreach (['CategoriesController', 'CategoryController'] as $controller) {
            $source = file_get_contents(self::SRC . "/admin/src/Controller/$controller.php");

            $this->assertDoesNotMatchRegularExpression('/\$category->(get|set)\(/', $source, $controller);
        }
    }
}
