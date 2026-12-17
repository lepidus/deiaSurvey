<?php

namespace APP\plugins\generic\deiaSurvey\tests;

use PHPUnit\Framework\TestCase;
use Smarty;

class QuestionnaireEscapingTest extends TestCase
{
    /** @dataProvider translatedValues */
    public function testEscapesValuesBeforeTranslation(string $file, string $key, string $parameter): void
    {
        $template = file_get_contents(dirname(__DIR__) . '/templates/' . $file);
        $lines = array_filter(explode("\n", $template), static function (string $line) use ($key): bool {
            return strpos($line, '{translate ') !== false && strpos($line, $key) !== false;
        });
        self::assertCount(1, $lines);

        $value = '"<b>A & B</b>"@example.org';
        $smarty = new Smarty();
        $smarty->assign('authorExternalType', 'email');
        $smarty->assign('authorExternalId', $value);
        $smarty->assign('applicationName', 'ojs2');
        $smarty->assign('userConsentSetting', [['contextName' => $value]]);
        // Echo the parameter even if the current translation omits it.
        $smarty->registerPlugin('function', 'translate', static function (array $params) use ($parameter): string {
            return $params[$parameter];
        });

        self::assertSame(htmlspecialchars($value, ENT_QUOTES, 'UTF-8'), $smarty->fetch('eval:' . trim(reset($lines))));
    }

    public static function translatedValues(): array
    {
        return [
            'questionnaire' => ['questionnairePage/index.tpl', '.externalId.', 'externalId'],
            'responses' => ['questionnairePage/responses.tpl', '.responsesFor.', 'externalId'],
            'migration' => ['questionnairePage/responses.tpl', '.dataMigration.', 'externalId'],
            'profile' => ['questionsInProfile.tpl', '.alreadyAnswered.', 'contextName'],
        ];
    }
}
