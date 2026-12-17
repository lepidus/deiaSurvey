<?php

namespace APP\plugins\generic\deiaSurvey\tests;

require_once __DIR__ . '/helpers/QuestionnaireSecurityTestCase.php';
import('classes.handler.Handler');
import('lib.pkp.classes.plugins.GenericPlugin');
require_once dirname(__DIR__) . '/DeiaSurveyPlugin.php';

use Application;
use Request;
use APP\plugins\generic\deiaSurvey\classes\DataCollectionEmailSender;
use APP\plugins\generic\deiaSurvey\classes\DeiaDataService;
use APP\plugins\generic\deiaSurvey\classes\OrcidClient;
use APP\plugins\generic\deiaSurvey\classes\QuestionnaireTokenService;
use DeiaSurveyPlugin;
use APP\plugins\generic\deiaSurvey\pages\deia\QuestionnaireHandler;
use APP\plugins\generic\deiaSurvey\tests\helpers\QuestionnaireSecurityTestCase;
use TemplateManager;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Response;
use Session;
use Illuminate\Database\Capsule\Manager as DB;
use Registry;
use HookRegistry;
use PluginRegistry;

class OrcidQuestionnaireTest extends QuestionnaireSecurityTestCase
{
    private Request $request;
    private $handler;
    private $httpClient;
    private array $input = [];
    private int $authorId;
    private string $token;
    private Session $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addSchemaFile('deiaQuestion');
        $this->addSchemaFile('deiaResponse');
        $this->initializeRequestRouter();
        $router = Application::get()->getRequest()->getRouter();
        $dispatcher = Application::get()->getRequest()->getDispatcher();
        $context = Application::getContextDAO()->getById($this->createTestContext());
        $settings = \DAORegistry::getDAO('PluginSettingsDAO');
        foreach (['enabled' => true, 'orcidProfileAPIPath' => 'https://pub.sandbox.orcid.org/',
            'orcidClientId' => 'APP-TEST', 'orcidClientSecret' => 'test-secret'] as $name => $value) {
            $settings->updateSetting($context->getId(), 'orcidprofileplugin', $name, $value);
        }
        $submissionId = DB::table('submissions')->insertGetId(['context_id' => $context->getId()]);
        $publicationId = DB::table('publications')->insertGetId(['submission_id' => $submissionId]);
        $this->authorId = DB::table('authors')->insertGetId([
            'email' => 'external@example.org', 'publication_id' => $publicationId,
        ]);
        $plugin = new DeiaSurveyPlugin();
        $plugin->pluginPath = 'plugins/generic/deiaSurvey';
        $plugin->addLocaleData();
        HookRegistry::register('Schema::get::author', [$plugin, 'editAuthorSchema']);
        $this->token = (new QuestionnaireTokenService())->create(\Services::get('author')->get($this->authorId));
        $plugins = &PluginRegistry::getPlugins('generic');
        $plugins['deiasurveyplugin'] = $plugin;
        $template = $this->getMockBuilder(TemplateManager::class)->disableOriginalConstructor()
            ->onlyMethods(['assign', 'display', 'addStyleSheet'])->getMock();
        Registry::set('templateManager', $template);
        $this->session = new Session();

        $this->request = $this->getMockBuilder(Request::class)->onlyMethods([
            'getContext', 'getUserVar', 'getQueryArray', 'getSession', 'redirect', 'redirectUrl', 'getDispatcher',
            'getRequestedOp', 'getUser', 'getServerHost',
        ])->getMock();
        $this->request->setRouter($router);
        $this->request->method('getDispatcher')->willReturn($dispatcher);
        $this->request->method('getContext')->willReturn($context);
        $this->request->method('getSession')->willReturn($this->session);
        $this->request->method('getUserVar')->willReturnCallback(fn ($name) => $this->input[$name] ?? null);
        $this->request->method('getQueryArray')->willReturnCallback(fn () => $this->input);
        $this->request->method('getRequestedOp')->willReturnCallback(
            fn () => isset($this->input['state']) ? 'orcidVerify' : 'index'
        );
        $this->request->method('getUser')->willReturn(null);
        $allowedHosts = json_decode((string) \Config::getVar('general', 'allowed_hosts'), true);
        $this->request->method('getServerHost')->willReturn($allowedHosts[0] ?? 'localhost');
        Registry::set('request', $this->request);
        $this->handler = $this->getMockBuilder(QuestionnaireHandler::class)
            ->onlyMethods(['createOrcidClient'])->getMock();
        $this->handler->method('createOrcidClient')->willReturnCallback(function ($plugin, $contextId) {
            return new OrcidClient($plugin, $contextId, $this->httpClient);
        });
        $this->input = ['authorId' => $this->authorId, 'authorToken' => $this->token, 'code' => 'oauth-code'];
    }

    public function testDefaultInvitationWithoutOrcidRetainsOnlyTheDirectLink(): void
    {
        $method = new \ReflectionMethod(DataCollectionEmailSender::class, 'withoutOrcidLink');
        $method->setAccessible(true);
        foreach (['en_US', 'pt_BR', 'es_ES'] as $locale) {
            $messages = new \LocaleFile($locale, dirname(__DIR__) . "/locale/{$locale}/emails.po");
            $default = $messages->translate('emails.requestCollectionContributorData.body');
            self::assertStringContainsString('ORCID', $default);
            $body = $method->invoke(new DataCollectionEmailSender(), $default, $locale);
            self::assertStringNotContainsString('ORCID', $body);
            self::assertSame(1, substr_count($body, '{$questionnaireUrl}'));
        }
    }

    public function testMemberApiRequestsOnlyAuthentication(): void
    {
        \DAORegistry::getDAO('PluginSettingsDAO')->updateSetting(
            $this->request->getContext()->getId(),
            'orcidprofileplugin',
            'orcidProfileAPIPath',
            OrcidClient::ORCID_API_URL_MEMBER_SANDBOX
        );
        $plugin = PluginRegistry::getPlugin('generic', 'deiasurveyplugin');
        $client = new OrcidClient($plugin, $this->request->getContext()->getId());
        $url = $client->buildOAuthUrl(['authorId' => $this->authorId, 'authorToken' => $this->token]);

        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('/authenticate', $query['scope']);
    }

    public function testCallbackRejectsWrongTokenBeforeContactingOrcid(): void
    {
        $this->input['authorToken'] = 'wrong-token';
        $client = $this->createMock(Client::class);
        $client->expects(self::never())->method('request');
        $this->httpClient = $client;

        $this->handler->orcidVerify([], $this->request);

        self::assertNull(\Services::get('author')->get($this->authorId)->getData('deiaOrcid'));
    }

    public function testAuthorizationRejectsWrongQuestionnaireToken(): void
    {
        $this->input['authorToken'] = 'wrong-token';
        $args = [];
        self::assertFalse($this->handler->authorize($this->request, $args, []));
    }

    public function testStartRejectsWrongTokenWithoutRedirecting(): void
    {
        $this->input['authorToken'] = 'wrong-token';
        $this->request->expects(self::never())->method('redirectUrl');
        self::assertFalse($this->handler->orcidAuthorize([], $this->request));
    }

    public function testCallbackWithoutStateDoesNotContactOrcid(): void
    {
        $this->assertCallbackDoesNotContactOrcid();
    }

    public function testCallbackWithWrongStateDoesNotContactOrcid(): void
    {
        $this->startOAuth();
        $this->input['state'] = 'wrong-state';
        $this->assertCallbackDoesNotContactOrcid();
    }

    public function testCallbackFromAnotherSessionDoesNotContactOrcid(): void
    {
        $this->startOAuth();
        $_SESSION = [];
        $this->assertCallbackDoesNotContactOrcid();
    }

    public function testExpiredStateDoesNotContactOrcid(): void
    {
        $originalNow = Carbon::getTestNow();
        $this->startOAuth();
        try {
            Carbon::setTestNow(now()->addMinutes(10));
            $this->assertCallbackDoesNotContactOrcid();
        } finally {
            Carbon::setTestNow($originalNow);
        }
    }

    public function testCallbackRejectsTokenRotatedAfterAuthorization(): void
    {
        $this->startOAuth();
        (new QuestionnaireTokenService())->create(\Services::get('author')->get($this->authorId));

        $this->assertCallbackDoesNotContactOrcid();
    }

    public function testStateIsBoundToItsContextAndConsumedOnce(): void
    {
        $this->startOAuth();
        $otherContextClient = new OrcidClient(new DeiaSurveyPlugin(), $this->createTestContext() + 100000);
        self::assertNull($otherContextClient->consumeOAuthState($this->input['state']));

        $client = new OrcidClient(new DeiaSurveyPlugin(), $this->createTestContext());
        self::assertSame(
            ['authorId' => $this->authorId, 'authorToken' => $this->token],
            $client->consumeOAuthState($this->input['state'])
        );
        self::assertNull($client->consumeOAuthState($this->input['state']));
    }

    public function testValidCallbackLinksOrcidOnceAndUsesTheSameRedirectUri(): void
    {
        $url = $this->startOAuth();
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $args = [];
        self::assertTrue($this->handler->authorize($this->request, $args, []));
        $client = $this->createMock(Client::class);
        $client->expects(self::once())->method('request')
            ->with('POST', self::anything(), self::callback(
                fn ($options) => $options['form_params']['redirect_uri'] === $query['redirect_uri']
            ))->willReturn(new Response(200, [], json_encode(['orcid' => '0000-0002-1825-0097'])));
        $this->httpClient = $client;
        $this->request->expects(self::once())->method('redirect')->with(
            null,
            null,
            'index',
            null,
            ['authorId' => $this->authorId, 'authorToken' => $this->token]
        );

        $this->handler->orcidVerify([], $this->request);
        $this->handler->orcidVerify([], $this->request);

        self::assertSame(
            'https://sandbox.orcid.org/0000-0002-1825-0097',
            \Services::get('author')->get($this->authorId)->getData('deiaOrcid')
        );
    }

    public function testExternalAnswerCountsOnlyInItsOwnContext(): void
    {
        DB::table('deia_responses')->insert([
            'deia_question_id' => $this->createDeiaQuestion(),
            'external_id' => 'external@example.org',
            'external_type' => 'email',
        ]);
        $author = \Services::get('author')->get($this->authorId);
        $service = new DeiaDataService();

        self::assertTrue($service->authorAlreadyAnsweredQuestionnaire(
            $author,
            $this->request->getContext()->getId()
        ));
        $otherContextId = DB::table('journals')->insertGetId([
            'path' => 'another-deia-journal',
            'primary_locale' => 'en_US',
            'enabled' => 1,
        ], 'journal_id');
        self::assertFalse($service->authorAlreadyAnsweredQuestionnaire($author, $otherContextId));
    }

    public function testCallbackDoesNotLinkOrcidAfterTheAuthorAnsweredByEmail(): void
    {
        DB::table('deia_responses')->insert([
            'deia_question_id' => $this->createDeiaQuestion(),
            'external_id' => 'external@example.org',
            'external_type' => 'email',
        ]);
        $this->request->expects(self::never())->method('redirect');

        $this->verifyOrcidReturnedByOAuth('0000-0002-1825-0097');

        self::assertNull(\Services::get('author')->get($this->authorId)->getData('deiaOrcid'));
    }

    public function testCallbackDoesNotReplaceTheLinkedOrcidAfterTheAuthorAnswered(): void
    {
        $linkedOrcid = 'https://sandbox.orcid.org/0000-0002-1825-0097';
        \Services::get('author')->edit(
            \Services::get('author')->get($this->authorId),
            ['deiaOrcid' => $linkedOrcid],
            \Application::get()->getRequest()
        );
        DB::table('deia_responses')->insert([
            'deia_question_id' => $this->createDeiaQuestion(),
            'external_id' => $linkedOrcid,
            'external_type' => 'orcid',
        ]);
        $this->request->expects(self::never())->method('redirect');

        $this->verifyOrcidReturnedByOAuth('0000-0001-5109-3700');

        self::assertSame($linkedOrcid, \Services::get('author')->get($this->authorId)->getData('deiaOrcid'));
    }

    public function testApiValidationRejectsWritingDeiaOrcidWithoutOAuth(): void
    {
        $plugin = new DeiaSurveyPlugin();
        HookRegistry::register('Author::validate', [$plugin, 'preventDeiaTokenApiWrite']);
        $author = \Services::get('author')->get($this->authorId);
        $publication = \Services::get('publication')->get($author->getData('publicationId'));
        $submission = \Services::get('submission')->get($publication->getData('submissionId'));
        $submission->setData('locale', 'en_US');
        $this->request->getContext()->setData('supportedSubmissionMetadataLocales', ['en_US']);
        $this->request->getContext()->setData('supportedSubmissionLocales', ['en_US']);
        $errors = \Services::get('author')->validate(
            VALIDATE_ACTION_EDIT,
            ['deiaOrcid' => 'https://orcid.org/0000-0002-1825-0097'],
            ['en_US'],
            'en_US'
        );
        self::assertArrayHasKey('deiaOrcid', $errors);
    }

    private function verifyOrcidReturnedByOAuth(string $orcid): void
    {
        $this->startOAuth();
        $client = $this->createMock(Client::class);
        $client->expects(self::once())->method('request')
            ->willReturn(new Response(200, [], json_encode(['orcid' => $orcid])));
        $this->httpClient = $client;

        $this->handler->orcidVerify([], $this->request);
    }

    private function assertCallbackDoesNotContactOrcid(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects(self::never())->method('request');
        $this->httpClient = $client;
        $this->handler->orcidVerify([], $this->request);
        self::assertNull(\Services::get('author')->get($this->authorId)->getData('deiaOrcid'));
    }

    private function startOAuth(): string
    {
        $url = '';
        $this->request->expects(self::once())->method('redirectUrl')
            ->willReturnCallback(function ($value) use (&$url) {
                $url = $value;
            });
        $this->handler->orcidAuthorize([], $this->request);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $query['state']);
        self::assertStringNotContainsString('authorId', $query['redirect_uri']);
        self::assertStringNotContainsString('authorToken', $query['redirect_uri']);
        self::assertStringNotContainsString($this->token, $query['redirect_uri']);
        $pending = $this->session->getSessionVar('deiaOrcidOAuth');
        self::assertStringNotContainsString($this->token, serialize($pending));
        self::assertArrayHasKey('encryptedAuthorToken', $pending);
        unset($this->input['authorId'], $this->input['authorToken']);
        $this->input['state'] = $query['state'];
        return $url;
    }
}
