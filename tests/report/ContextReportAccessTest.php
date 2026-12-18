<?php

namespace APP\plugins\generic\deiaSurvey\tests\report;

use APP\core\Application;
use APP\core\Request;
use APP\plugins\generic\deiaSurvey\report\DeiaSurveyReportForm;
use PKP\security\Role;
use PKP\tests\PKPTestCase;
use PKP\user\User;
use PHPUnit\Framework\Attributes\DataProvider;

class ContextReportAccessTest extends PKPTestCase
{
    #[DataProvider('contextReportRequests')]
    public function testRequiresManagerInCurrentContext(
        string $type,
        ?int $roleId,
        int $membershipContextId,
        bool $hasCsrfToken,
        bool $expected
    ): void {
        $user = null;
        if ($roleId !== null) {
            $role = new Role();
            $role->setId($roleId);
            $user = $this->getMockBuilder(User::class)->onlyMethods(['getRoles'])->getMock();
            $user->method('getRoles')->willReturnCallback(function ($contextId) use ($membershipContextId, $role) {
                return $contextId === $membershipContextId ? [$role] : [];
            });
        }

        $context = Application::getContextDAO()->newDataObject();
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

    public static function contextReportRequests(): array
    {
        return [
            'manager summary' => ['context', Role::ROLE_ID_MANAGER, 7, true, true],
            'manager detail' => ['contextDetailed', Role::ROLE_ID_MANAGER, 7, true, true],
            'section editor summary' => ['context', Role::ROLE_ID_SUB_EDITOR, 7, true, false],
            'section editor detail' => ['contextDetailed', Role::ROLE_ID_SUB_EDITOR, 7, true, false],
            'manager elsewhere' => ['contextDetailed', Role::ROLE_ID_MANAGER, 8, true, false],
            'anonymous' => ['contextDetailed', null, 7, true, false],
            'missing CSRF token' => ['contextDetailed', Role::ROLE_ID_MANAGER, 7, false, false],
            'unexpected report type' => ['unknown', Role::ROLE_ID_MANAGER, 7, true, false],
        ];
    }
}
