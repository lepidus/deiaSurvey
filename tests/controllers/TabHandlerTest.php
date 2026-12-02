<?php

namespace APP\plugins\generic\deiaSurvey\tests\controllers;

require_once(dirname(__DIR__, 2) . '/autoload.php');
import('lib.pkp.tests.PKPTestCase');
import('classes.handler.Handler');
import('lib.pkp.classes.core.JSONMessage');

use \PKPTestCase;
require_once(dirname(__DIR__, 2) . "/classes/controllers/TabHandler.inc.php");

use \TabHandler;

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
