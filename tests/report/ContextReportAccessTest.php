<?php

namespace APP\plugins\generic\deiaSurvey\tests\report;

require_once(dirname(__DIR__, 2) . '/autoload.php');

import('lib.pkp.tests.PKPTestCase');
import('classes.core.Request');
import('lib.pkp.classes.user.User');
import('classes.journal.Journal');
import('lib.pkp.classes.security.Role');

use PKPTestCase;
use Request;
use User;
use APP\plugins\generic\deiaSurvey\report\DeiaSurveyReportForm;

class ContextReportAccessTest extends PKPTestCase
{
    /**
     * @dataProvider contextReportRequests
     */
    public function testRequiresManagerInCurrentContext(
        string $type,
        ?int $roleId,
        int $membershipContextId,
        bool $hasCsrfToken,
        bool $expected
    ): void {
        $user = null;
        if ($roleId !== null) {
            $role = new \Role();
            $role->setId($roleId);
            $user = $this->getMockBuilder(User::class)->onlyMethods(['getRoles'])->getMock();
            $user->method('getRoles')->willReturnCallback(function ($contextId) use ($membershipContextId, $role) {
                return $contextId === $membershipContextId ? [$role] : [];
            });
        }

        $context = new \Journal();
        $context->setId(7);
        $request = $this->getMockBuilder(Request::class)
            ->onlyMethods(['getUser', 'getContext', 'isPost', 'checkCSRF'])
            ->getMock();
        $request->method('getUser')->willReturn($user);
        $request->method('getContext')->willReturn($context);
        $request->method('isPost')->willReturn(true);
        $request->method('checkCSRF')->willReturn($hasCsrfToken);

        $form = (new \ReflectionClass(DeiaSurveyReportForm::class))->newInstanceWithoutConstructor();
        self::assertSame($expected, $form->validateReportGeneration(['reportType' => $type], $request));
    }

    public function contextReportRequests(): array
    {
        return [
            'manager summary' => ['context', ROLE_ID_MANAGER, 7, true, true],
            'manager detail' => ['contextDetailed', ROLE_ID_MANAGER, 7, true, true],
            'section editor summary' => ['context', ROLE_ID_SUB_EDITOR, 7, true, false],
            'section editor detail' => ['contextDetailed', ROLE_ID_SUB_EDITOR, 7, true, false],
            'manager elsewhere' => ['contextDetailed', ROLE_ID_MANAGER, 8, true, false],
            'anonymous' => ['contextDetailed', null, 7, true, false],
            'missing CSRF token' => ['contextDetailed', ROLE_ID_MANAGER, 7, false, false],
            'unexpected report type' => ['unknown', ROLE_ID_MANAGER, 7, true, false],
        ];
    }
}
