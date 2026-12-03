<?php

namespace APP\plugins\generic\deiaSurvey\tests\controllers;

use PKP\tests\PKPTestCase;
use APP\plugins\generic\deiaSurvey\classes\controllers\TabHandler;

class TabHandlerTest extends PKPTestCase
{
    public function testAnonymousSaveIsRejectedBeforeConstructingTheForm(): void
    {
        $request = new class () {
            public function isPost(): bool
            {
                return true;
            }

            public function getUser()
            {
                return null;
            }
        };

        $response = (new TabHandler())->saveDeiaData([], $request);

        self::assertFalse($response->getStatus());
    }
}
