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

namespace Kunena\Tests\Unit\Libraries\Kunena\User;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\Tables\KunenaUsers;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The setting of a member "Display Age Or Birthdate": 0 his age, 1 his birthdate, 2 his birthday (day and month), 3 hidden. The
 * choices 2 and 3 of Kunena 7.1 showed the whole birthdate to every visitor. He sees his profile as the others do.
 */
final class KunenaUserBirthdateTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        $site = $this->createStub(CMSApplicationInterface::class);
        $site->method('getDispatcher')->willReturn(new Dispatcher());

        $this->saved = [
            'config'      => (new ReflectionProperty(KunenaConfig::class, 'instance'))->getValue(),
            'application' => Factory::$application,
            'language'    => Factory::$language,
        ];

        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => []]));
        Factory::$application = $site;

        $texts = [
            'COM_KUNENA_LIB_DATE_FMT' => 'd M Y', 'COM_KUNENA_LIB_DATE_DAY_MONTH_FMT' => 'd M', 'JUNE_SHORT' => 'Jun',
            'COM_KUNENA_LIB_TIME_AGO' => '%s ago', 'COM_KUNENA_LIB_DATETIME_UNKNOWN' => 'Unknown',
            'COM_KUNENA_AGE'          => 'Age', 'COM_KUNENA_MYPROFILE_BIRTHDATE' => 'Birthdate',
        ];
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(static fn ($key) => $texts[$key] ?? $key);
        $language->method('getTag')->willReturn('en-GB');
        Factory::$language = $language;

        // Loading the helper makes the current user: it needs a database and the avatars.
        if (!class_exists(KunenaUserHelper::class, false)) {
            $db = $this->createStub(DatabaseDriver::class);
            $db->method('getTableColumns')->willReturn(['userid' => 'int']);
            $avatars   = new ReflectionProperty(KunenaAvatar::class, 'instance');
            $container = Factory::$container;
            $oldAvatar = $avatars->getValue();

            Factory::$container = (new Container())->set(DatabaseInterface::class, $db)->set('DatabaseDriver', $db);
            $avatars->setValue(null, new KunenaAvatar());

            try {
                class_exists(KunenaUserHelper::class);
            } finally {
                Factory::$container = $container;
                $avatars->setValue(null, $oldAvatar);
            }
        }

        $this->saved['me'] = (new ReflectionProperty(KunenaUserHelper::class, '_me'))->getValue();
        (new ReflectionProperty(KunenaUserHelper::class, '_me'))->setValue(null, self::bare(KunenaUser::class, ['userid' => 9]));
    }

    protected function tearDown(): void
    {
        if (!$this->saved) {
            return;
        }

        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        (new ReflectionProperty(KunenaUserHelper::class, '_me'))->setValue(null, $this->saved['me']);
        Factory::$application = $this->saved['application'];
        Factory::$language    = $this->saved['language'];
    }

    private function member(?int $display, ?string $birthdate = '2000-06-15'): KunenaUser
    {
        return self::bare(KunenaUser::class, ['userid' => 5, 'birthdate' => $birthdate, 'displayAgeBirthdate' => $display]);
    }

    /**
     * The current user: a visitor (an other member), or the member himself.
     */
    private function viewAs(int $userid): void
    {
        (new ReflectionProperty(KunenaUserHelper::class, '_me'))->setValue(null, self::bare(KunenaUser::class, ['userid' => $userid]));
    }

    /**
     * @return  array<string,array{int}>
     */
    public static function viewers(): array
    {
        return ['a visitor' => [9], 'the member himself' => [5]];
    }

    #[DataProvider('viewers')]
    public function testTheChoiceAgeShowsTheYearsOnly(int $viewer): void
    {
        $this->viewAs($viewer);
        $member = $this->member(0);

        $this->assertTrue($member->hasBirthdate());
        $this->assertSame((string) $member->getAge(), $member->getBirthdateDisplay());
        $this->assertMatchesRegularExpression('/^\d+$/', $member->getBirthdateDisplay());
        $this->assertSame('Age', $member->getBirthdateLabel());
    }

    #[DataProvider('viewers')]
    public function testTheChoiceBirthdateShowsTheFullDate(int $viewer): void
    {
        $this->viewAs($viewer);

        // A value which is not loaded is the default of the column.
        foreach ([1, null] as $choice) {
            $member = $this->member($choice);

            $this->assertTrue($member->hasBirthdate());
            $this->assertStringContainsString('>15 Jun 2000</span>', $member->getBirthdateDisplay());
            $this->assertStringContainsString('title="', $member->getBirthdateDisplay());
            $this->assertSame('Birthdate', $member->getBirthdateLabel());
        }
    }

    #[DataProvider('viewers')]
    public function testTheChoiceBirthdayShowsTheDayAndTheMonthOnly(int $viewer): void
    {
        $this->viewAs($viewer);

        // The dates before 1902 are "Unknown" in toKunena().
        foreach (['2000-06-15', '1900-06-15'] as $birthdate) {
            $member = $this->member(2, $birthdate);

            $this->assertTrue($member->hasBirthdate());
            $this->assertSame('15 Jun', $member->getBirthdateDisplay());
            $this->assertSame('Birthdate', $member->getBirthdateLabel());
        }
    }

    #[DataProvider('viewers')]
    public function testTheChoiceHiddenAndAnUnknownNumberShowNothing(int $viewer): void
    {
        $this->viewAs($viewer);

        foreach ([3, 7, -1] as $choice) {
            $this->assertFalse($this->member($choice)->hasBirthdate(), (string) $choice);
            $this->assertSame('', $this->member($choice)->getBirthdateDisplay(), (string) $choice);
            $this->assertSame('', $this->member($choice)->profileIcon('birthdate'), (string) $choice);
        }
    }

    #[DataProvider('viewers')]
    public function testNoBirthdateShowsNothing(int $viewer): void
    {
        $this->viewAs($viewer);

        foreach ([0, 1, 2, 3, null, 7] as $choice) {
            foreach ([null, '', '1000-01-01'] as $birthdate) {
                $this->assertFalse($this->member($choice, $birthdate)->hasBirthdate());
                $this->assertSame('', $this->member($choice, $birthdate)->getBirthdateDisplay());
            }
        }

        // A birthdate in the future has no age (not "0").
        $future = $this->member(0, gmdate('Y-m-d', strtotime('+2 years')));
        $this->assertFalse($future->hasBirthdate());
        $this->assertSame('', $future->getBirthdateDisplay());
    }

    /**
     * The option of the configuration for new users.
     *
     * @param   array<string, mixed>  $config
     */
    private function option(array $config): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => $config]));
    }

    /**
     * @return  array<string,array{array,int}>
     */
    public static function options(): array
    {
        $cases = ['no option' => [[], 2]];

        foreach ([0, 1, 2, 3] as $choice) {
            $cases["number $choice"] = [['defaultDisplayAgeBirthdate' => $choice], $choice];
            $cases["text $choice"]   = [['defaultDisplayAgeBirthdate' => (string) $choice], $choice];
        }

        foreach (['', 'abc', 7, -1, null] as $wrong) {
            $cases['wrong ' . var_export($wrong, true)] = [['defaultDisplayAgeBirthdate' => $wrong], 2];
        }

        return $cases;
    }

    #[DataProvider('options')]
    public function testANewProfileGetsTheChoiceOfTheConfiguration(array $config, int $expected): void
    {
        $this->option($config);

        $this->assertSame($expected, KunenaUser::getDefaultBirthdateChoice());
    }

    /**
     * A user who is loaded, with a profile (its stored choice) or without one.
     */
    private function load(bool $exists, ?int $stored): KunenaUser
    {
        $table = $this->createStub(KunenaUsers::class);
        $table->method('load')->willReturn($exists);
        $table->method('getProperties')->willReturn(['userid' => 5, 'displayAgeBirthdate' => $stored]);

        $user = $this->getStubBuilder(KunenaUser::class)->disableOriginalConstructor()->onlyMethods(['getTable'])->getStub();
        $user->method('getTable')->willReturn($table);

        $this->assertSame($exists, $user->load(5));

        return $user;
    }

    public function testALoadedUserWithoutAProfileHasTheChoiceOfTheConfiguration(): void
    {
        $this->option(['defaultDisplayAgeBirthdate' => '3']);

        $this->assertSame(3, $this->load(false, null)->displayAgeBirthdate);
        $this->assertSame(1, $this->load(true, 1)->displayAgeBirthdate, 'A profile keeps its stored choice.');
    }

    public function testTheBirthdateDoesNotLookAtTheVisitor(): void
    {
        $source = Files::read('src/libraries/kunena/src/User/KunenaUser.php');

        $this->assertStringNotContainsString('showsBirthdate', $source);
        $this->assertSame(1, preg_match('/private function getBirthdateChoice\(.*?public function getAge\(/s', $source, $m));
        $this->assertStringNotContainsString('isMyself', $m[0]);
    }

    public function testTheAgeIsCountedFromTheBirthdate(): void
    {
        $this->assertSame(25, $this->member(0)->getAge(gmmktime(12, 0, 0, 6, 14, 2026)));
        $this->assertSame(26, $this->member(0)->getAge(gmmktime(12, 0, 0, 6, 15, 2026)));
        $this->assertNull(self::bare(KunenaUser::class, ['birthdate' => '1000-01-01'])->getAge());
    }

    /**
     * A birthdate after today is no age (the difference of the dates counted it as one: born in 2035, aged 8), and the saves of the
     * profile (the site and the backend) take no such date: only the field of the browser refused it.
     */
    public function testABirthdateInTheFutureIsNoAge(): void
    {
        $this->assertNull(self::bare(KunenaUser::class, ['birthdate' => '2035-06-01'])->getAge(gmmktime(12, 0, 0, 6, 14, 2026)));

        foreach (['src/site/src/Controllers/UserController.php', 'src/admin/src/Controller/UserController.php'] as $file) {
            $this->assertStringContainsString("\$birthdate > Factory::getDate()->format('Y-m-d')", Files::read($file), $file);
        }
    }

    /**
     * The icon next to the posts (its tooltip had the birthdate): the icon needs the template of a site, its code is read.
     */
    public function testTheIconNextToThePostsFollowsTheChoice(): void
    {
        $source = Files::read('src/libraries/kunena/src/User/KunenaUser.php');

        $this->assertSame(1, preg_match("/case 'birthdate':\\s*(if \\(!\\\$this->hasBirthdate\\(\\)\\) \\{\\s*return '';.*?)case 'location':/s", $source, $m));
        $this->assertStringContainsString("0       => Text::sprintf('COM_KUNENA_MYPROFILE_AGE_AGE', \$this->getBirthdateDisplay())", $m[1]);
        $this->assertStringContainsString("1       => Text::sprintf('COM_KUNENA_MYPROFILE_BIRTHDATE_BIRTHDATE', KunenaDate::", $m[1]);
        $this->assertStringContainsString("default => Text::sprintf('COM_KUNENA_MYPROFILE_BIRTHDATE_BIRTHDATE', \$this->getBirthdateDisplay())", $m[1]);
        $this->assertSame(1, substr_count($m[1], 'toKunena('), 'The full date is for the choice "birthdate" only.');
        $this->assertStringContainsString('$this->escape($title)', $m[1]);
    }

    public function testTheLayoutsShowWhatTheMemberChose(): void
    {
        $profiles = [
            'src/site/template/agora/layouts/user/item/summary/default.php'   => '$this->profile',
            'src/site/template/aurelia/layouts/user/item/summary/default.php' => '$this->profile',
            'src/site/template/aurelia/layouts/user/profile/horizontal.php'   => '$user',
            'src/site/template/aurelia/layouts/user/profile/default.php'      => '$user',
        ];

        foreach ($profiles as $file => $profile) {
            $source = Files::read($file);

            $this->assertStringContainsString('<?php if (' . $profile . '->hasBirthdate()) :', $source, $file);
            $this->assertDoesNotMatchRegularExpression('/->birthdate\b/', $source, $file);

            if (str_ends_with($file, 'profile/default.php')) {
                $this->assertStringContainsString("\$user->profileIcon('birthdate')", $source, $file);
            } else {
                $this->assertStringContainsString($profile . '->getBirthdateLabel()', $source, $file);
                $this->assertStringContainsString($profile . '->getBirthdateDisplay()', $source, $file);
            }
        }
    }

    /**
     * The backend loads com_kunena.ini of the site, not com_kunena.views.ini: the texts of the setting are for both forms.
     */
    public function testTheTextsOfTheSettingAreInTheFileOfBothForms(): void
    {
        $texts = Files::language('src/site/language/en-GB/com_kunena.ini');

        $this->assertSame('Display Age Or Birthdate', $texts['COM_KUNENA_USER_DISPLAY_AGE_BIRTHDATE'] ?? null);
        $this->assertSame('Age', $texts['COM_KUNENA_AGE'] ?? null);
        $this->assertSame('Birthdate', $texts['COM_KUNENA_BIRTHDATE'] ?? null);
        $this->assertSame('Day and month only (birthday)', $texts['COM_KUNENA_BIRTHDAY'] ?? null);
        $this->assertSame('Hidden', $texts['COM_KUNENA_HIDDEN'] ?? null);
        $this->assertArrayHasKey('COM_KUNENA_MYPROFILE_AGE_AGE', $texts);
        $this->assertSame('d M', Files::language('src/admin/language/en-GB/com_kunena.libraries.ini')['COM_KUNENA_LIB_DATE_DAY_MONTH_FMT'] ?? null);
    }

    /**
     * The birthday has no year in any language, and the translations of the setting moved to the file of both forms too.
     */
    public function testTheBirthdayHasNoYearInAnyLanguage(): void
    {
        $files = glob(Files::path('src/admin/language') . '/*/com_kunena.libraries.ini');
        $this->assertGreaterThan(60, \count($files));

        foreach ($files as $file) {
            $tag    = basename(\dirname($file));
            $format = Files::language("src/admin/language/$tag/com_kunena.libraries.ini")['COM_KUNENA_LIB_DATE_DAY_MONTH_FMT'] ?? '';

            $this->assertMatchesRegularExpression('/[dj]/', $format, $tag);
            $this->assertMatchesRegularExpression('/[mnMF]/', $format, $tag);
            $this->assertDoesNotMatchRegularExpression('/[YyoxXcrU]/', $format, $tag);

            $views = Files::language("src/site/language/$tag/com_kunena.views.ini");
            $this->assertArrayNotHasKey('COM_KUNENA_USER_DISPLAY_AGE_BIRTHDATE', $views, $tag);
            $this->assertArrayNotHasKey('COM_KUNENA_AGE', $views, $tag);
            $this->assertArrayNotHasKey('COM_KUNENA_BIRTHDATE', $views, $tag);
        }
    }
    /**
     * On 15 June at 02:00 in Auckland it is still 14 June in UTC.
     */
    public function testTheAgeChangesAtMidnightOfTheSite(): void
    {
        $saved = Factory::$application;
        $site  = $this->createStub(CMSApplicationInterface::class);
        $site->method('get')->willReturnCallback(static fn (string $name, mixed $default = null): mixed => $name === 'offset' ? 'Pacific/Auckland' : $default);
        Factory::$application = $site;

        try {
            $this->assertSame(25, $this->member(0)->getAge(gmmktime(10, 0, 0, 6, 14, 2026)));
            $this->assertSame(26, $this->member(0)->getAge(gmmktime(14, 0, 0, 6, 14, 2026)));
        } finally {
            Factory::$application = $saved;
        }
    }
}
