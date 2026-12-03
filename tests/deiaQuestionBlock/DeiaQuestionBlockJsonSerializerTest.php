<?php

namespace APP\plugins\generic\deiaSurvey\tests\deiaQuestionBlock;

use APP\plugins\generic\deiaSurvey\classes\deiaQuestion\DeiaQuestion;
use APP\plugins\generic\deiaSurvey\classes\deiaQuestionBlock\DeiaQuestionBlock;
use APP\plugins\generic\deiaSurvey\classes\deiaResponseOption\DeiaResponseOption;
use APP\plugins\generic\deiaSurvey\classes\importExport\DeiaQuestionBlockJsonSerializer;
use PKP\facades\Locale;
use PKP\plugins\Hook;
use PKP\tests\PKPTestCase;

class DeiaQuestionBlockJsonSerializerTest extends PKPTestCase
{
    public function testSerializeBlockWithoutQuestions(): void
    {
        $block = new DeiaQuestionBlock();
        $block->setData('title', ['en' => 'Funding DEIA questions']);
        $block->setData('description', ['en' => 'Questions about funding access.']);
        $block->setActive(1);
        $block->setSequence(2);

        $serializer = new DeiaQuestionBlockJsonSerializer();

        self::assertEquals(
            [
                'plugin' => 'deiaSurvey',
                'blocks' => [
                    [
                        'title' => ['en' => 'Funding DEIA questions'],
                        'description' => ['en' => 'Questions about funding access.'],
                        'questions' => [],
                    ],
                ],
            ],
            $serializer->serializeBlocks([$block])
        );
    }

    public function testSerializeBlockWithQuestions(): void
    {
        $question = new DeiaQuestion();
        $question->setQuestionType(DeiaQuestion::TYPE_TEXTAREA);
        $question->setData('questionText', ['en' => 'Describe your funding access']);
        $question->setData('questionDescription', ['en' => 'Use as much detail as needed.']);
        $question->setSequence(1);

        $block = new DeiaQuestionBlock();
        $block->setData('title', ['en' => 'Funding DEIA questions']);
        $block->setData('description', ['en' => 'Questions about funding access.']);
        $block->setActive(0);
        $block->setSequence(1);
        $block->setData('questions', [777 => $question]);

        $serializer = new DeiaQuestionBlockJsonSerializer();
        $serialized = $serializer->serializeBlocks([$block]);

        self::assertEquals(
            [
                [
                    'questionType' => 'TYPE_TEXTAREA',
                    'questionText' => ['en' => 'Describe your funding access'],
                    'questionDescription' => ['en' => 'Use as much detail as needed.'],
                    'responseOptions' => [],
                ],
            ],
            $serialized['blocks'][0]['questions']
        );
        self::assertSame([0], array_keys($serialized['blocks'][0]['questions']));
    }

    public function testSerializeQuestionResponseOptions(): void
    {
        $firstOption = new DeiaResponseOption();
        $firstOption->setData('optionText', ['en' => 'Grant funding']);
        $firstOption->setHasInputField(false);
        $firstOption->setData('sequence', 1);

        $secondOption = new DeiaResponseOption();
        $secondOption->setData('optionText', ['en' => 'Other']);
        $secondOption->setHasInputField(true);
        $secondOption->setData('sequence', 2);

        $question = new DeiaQuestion();
        $question->setQuestionType(DeiaQuestion::TYPE_CHECKBOXES);
        $question->setData('questionText', ['en' => 'Which funding sources apply?']);
        $question->setData('questionDescription', ['en' => 'Select all that apply.']);
        $question->setSequence(1);
        $question->setData('responseOptions', [
            888 => $firstOption,
            889 => $secondOption,
        ]);

        $block = new DeiaQuestionBlock();
        $block->setData('title', ['en' => 'Funding DEIA questions']);
        $block->setData('description', ['en' => 'Questions about funding access.']);
        $block->setActive(0);
        $block->setSequence(1);
        $block->setData('questions', [$question]);

        $serializer = new DeiaQuestionBlockJsonSerializer();
        $serialized = $serializer->serializeBlocks([$block]);

        self::assertEquals(
            [
                [
                    'optionText' => ['en' => 'Grant funding'],
                    'hasInputField' => false,
                ],
                [
                    'optionText' => ['en' => 'Other'],
                    'hasInputField' => true,
                ],
            ],
            $serialized['blocks'][0]['questions'][0]['responseOptions']
        );
        self::assertSame([0, 1], array_keys($serialized['blocks'][0]['questions'][0]['responseOptions']));
    }

    public function testExportPreservesLocalizedTextWithTranslationFallback(): void
    {
        $localizedText = ['pt_BR' => 'Texto cadastrado para exportação', 'en' => 'Registered text for export', 'es' => ''];
        $option = new DeiaResponseOption();
        $option->setData('optionText', $localizedText);
        $option->setHasInputField(false);

        $question = new DeiaQuestion();
        $question->setQuestionType(DeiaQuestion::TYPE_RADIO_BUTTONS);
        $question->setData('questionText', $localizedText);
        $question->setData('questionDescription', $localizedText);
        $question->setData('responseOptions', [$option]);

        $block = new DeiaQuestionBlock();
        $block->setData('title', $localizedText);
        $block->setData('description', $localizedText);
        $block->setData('questions', [$question]);

        $hooks = &Hook::getHooks();
        $originalHooks = $hooks;
        Hook::add('Locale::translate', function (string $hookName, array $args): bool {
            // Simulate the temporary identifier returned by Default Translation when no translation exists.
            $args[0] = $args[1] . '6b1046adafb04';
            return Hook::ABORT;
        }, Hook::SEQUENCE_CORE);

        try {
            $serializedBlock = (new DeiaQuestionBlockJsonSerializer())->serializeBlocks([$block])['blocks'][0];
        } finally {
            $hooks = $originalHooks;
        }

        $serializedQuestion = $serializedBlock['questions'][0];
        self::assertSame($localizedText, $serializedBlock['title']);
        self::assertSame($localizedText, $serializedBlock['description']);
        self::assertSame($localizedText, $serializedQuestion['questionText']);
        self::assertSame($localizedText, $serializedQuestion['questionDescription']);
        self::assertSame($localizedText, $serializedQuestion['responseOptions'][0]['optionText']);
    }

    public function testSerializeQuestionTranslationKeysAsText(): void
    {
        $question = new DeiaQuestion();
        $question->setQuestionType(DeiaQuestion::TYPE_TEXT_FIELD);
        $question->setData('questionText', 'common.cancel');
        $question->setData('questionDescription', '');
        $question->setSequence(1);

        $block = new DeiaQuestionBlock();
        $block->setData('title', ['en' => 'Funding DEIA questions']);
        $block->setData('description', []);
        $block->setActive(0);
        $block->setSequence(1);
        $block->setData('questions', [$question]);

        $serializer = new DeiaQuestionBlockJsonSerializer();
        $serialized = $serializer->serializeBlocks([$block]);

        self::assertSame(
            __('common.cancel'),
            $serialized['blocks'][0]['questions'][0]['questionText'][Locale::getLocale()]
        );
        self::assertArrayNotHasKey('isTranslated', $serialized['blocks'][0]['questions'][0]);
    }
}
