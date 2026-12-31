<?php

namespace Kunena\Tests\Unit\Controllers;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Site\Controllers\UserController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AvatarUploadAuthorisationTest extends TestCase
{
    protected function setUp(): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);
        require_once __DIR__ . '/../Upload/fixtures/ajax_upload_stubs.php';
        require_once __DIR__ . '/../../../src/libraries/kunena/src/Upload/KunenaUpload.php';
        require_once __DIR__ . '/../../../src/site/src/Controllers/UserController.php';
    }

    public static function rejectedUsers(): array
    {
        return [
            'guest' => [0, true, false],
            'missing user' => [123, false, false],
            'guest with existing record' => [123, true, true],
            'zero id' => [0, false, true],
        ];
    }

    #[DataProvider('rejectedUsers')]
    public function testUnauthorisedUsersAreRejected(int $id, bool $guest, bool $exists): void
    {
        $controller = $this->controller($id, $guest, $exists);

        try {
            $controller->upload();
            $this->fail('Unauthorised upload was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertSame(403, $exception->getCode());
        }
    }

    public function testExistingUserReachesUploadProcessing(): void
    {
        $controller = $this->controller(123, false, true);

        $this->expectException(\Error::class);
        $this->expectExceptionMessage('upload processing reached');
        $controller->upload();
    }

    public function testTheOptionIsCheckedByTheServer(): void
    {
        $controller = $this->controller(123, false, true, 0);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(403);
        $controller->upload();
    }

    private function controller(int $id, bool $guest, bool $exists, int $allowed = 1): UserController
    {
        Factory::$application = new class ($id, $guest) {
            public function __construct(private int $id, private bool $guest) {}
            public function getIdentity() { return (object) ['id' => $this->id, 'guest' => $this->guest]; }
        };
        KunenaFactory::$user = new class ($exists) {
            public function __construct(private bool $exists) {}
            public function exists() { return $this->exists; }
            public function tryAuthorise($action) { return null; }
        };

        $controller = new UserController();
        $controller->config = (object) ['allowAvatarUpload' => $allowed];
        $controller->input = new class () {
            public function getWord($name, $default) { return 'json'; }
            public function getString($name) { throw new \Error('upload processing reached'); }
        };

        return $controller;
    }
}
