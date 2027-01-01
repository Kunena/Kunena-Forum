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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic\Rate;

use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRate;
use Kunena\Forum\Libraries\Response\KunenaResponseJson;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * Who may rate a topic: a user, once, with one to five stars, and not the topic he started.
 */
final class KunenaRateTest extends LibraryTestCase
{
    private const int AUTHOR = 10;

    private const int USER = 20;

    protected function setUp(): void
    {
        parent::setUp();

        // The class writes the table itself.
        DBTestHelper::markDirty('#__kunena_rate');

        $this->user(self::AUTHOR);
        $this->user(self::USER);
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Topic', 'first_post_id' => 5, 'first_post_userid' => self::AUTHOR]);
    }

    private function rate(int $userid, mixed $stars): KunenaResponseJson
    {
        $rate           = new KunenaRate();
        $rate->topic_id = 1;
        $rate->rate     = $stars;
        $level          = ob_get_level();

        // The answer ends up to ten buffers of the output: not the one of PHPUnit.
        for ($i = 0; $i < 10; $i++) {
            ob_start();
        }

        try {
            return $rate->save(KunenaUserHelper::get($userid));
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    private function refusal(KunenaResponseJson $response): string
    {
        $this->assertFalse($response->success);

        return $response->data['exceptions'][0]['message'];
    }

    public function testAUserRatesATopicOnce(): void
    {
        $this->assertTrue($this->rate(self::USER, 4)->success);
        $this->assertSame('COM_KUNENA_RATE_ALLREADY', $this->refusal($this->rate(self::USER, 5)));
        $this->assertSame([['topic_id' => '1', 'userid' => '20', 'rate' => '4']], array_map(
            static fn (array $row): array => array_map(strval(...), $row),
            $this->fetchAll('SELECT topic_id, userid, rate FROM #__kunena_rate'),
        ));
    }

    /**
     * The rating of the topic is stored with the vote, and nothing else of the topic: a save of the whole topic after it took back the
     * lock of a moderator or a reply of the same moment.
     */
    public function testTheTopicHasItsNewRating(): void
    {
        $this->insertRow('#__kunena_rate', ['topic_id' => 1, 'userid' => 99, 'rate' => 2, 'time' => '2026-01-01 00:00:00']);
        $this->assertTrue($this->rate(self::USER, 4)->success);
        $this->assertSame(3, (int) $this->fetchAll('SELECT rating FROM #__kunena_topics WHERE id = 1')[0]['rating']);
    }

    public function testTheOneWhoStartedTheTopicAGuestAndABannedUserDoNotRate(): void
    {
        $this->user(30, ['banned' => '9999-12-31 23:59:59']);

        $this->assertSame('COM_KUNENA_RATE_NOT_YOURSELF', $this->refusal($this->rate(self::AUTHOR, 5)));
        $this->assertSame('COM_KUNENA_RATE_LOGIN', $this->refusal($this->rate(0, 5)));
        $this->assertSame('COM_KUNENA_RATE_NOT_ALLOWED_WHEN_BANNED', $this->refusal($this->rate(30, 5)));
        $this->assertSame(0, $this->countRows('#__kunena_rate'));
    }

    public function testOnlyOneToFiveStars(): void
    {
        foreach ([0, 6, -1, 'x'] as $stars) {
            $response = $this->rate(self::USER, $stars);

            $this->assertSame('Bad Request', $this->refusal($response), (string) $stars);
            $this->assertSame(400, $response->code);
        }

        $this->assertSame(0, $this->countRows('#__kunena_rate'));
    }
}
