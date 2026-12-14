<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once(__DIR__ . '/../autoload.php');

use APP\plugins\generic\deiaSurvey\classes\DeiaDataService;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;
use PHPUnit\Framework\TestCase;

class ProfileResponseTest extends TestCase
{
    public function testUnreadableAnswersCannotReplaceStoredResponses(): void
    {
        $service = new DeiaDataService();
        foreach ([DeiaQuestion::TYPE_CHECKBOXES, DeiaQuestion::TYPE_RADIO_BUTTONS] as $type) {
            foreach (['base64:legacy', 'invalid', null] as $stored) {
                $answer = $service->profileResponse($type, $stored, null);
                self::assertSame([], $answer['value']);
                self::assertTrue($service->hasUnreadableResponses([['questions' => [['response' => $answer]]]]));
            }
            self::assertSame([2], $service->profileResponse($type, [2], null)['value']);
            self::assertTrue($service->profileResponse($type, [2], 'base64:legacy')['unreadable']);
        }
        self::assertSame('2', $service->profileResponse(DeiaQuestion::TYPE_DROP_DOWN_BOX, '2', null)['value']);
        self::assertFalse($service->hasUnreadableResponses([['questions' => [['response' => ['value' => []]]]]]));
    }
}
