<?php

namespace APP\plugins\generic\deiaSurvey\classes;

use APP\plugins\generic\deiaSurvey\classes\OrcidConfiguration;

class OrcidClient
{
    private const OAUTH_SESSION_KEY = 'deiaOrcidOAuth';
    public const ORCID_URL = 'https://orcid.org/';
    public const ORCID_URL_SANDBOX = 'https://sandbox.orcid.org/';
    public const ORCID_API_URL_PUBLIC = 'https://pub.orcid.org/';
    public const ORCID_API_URL_PUBLIC_SANDBOX = 'https://pub.sandbox.orcid.org/';
    public const ORCID_API_URL_MEMBER = 'https://api.orcid.org/';
    public const ORCID_API_URL_MEMBER_SANDBOX = 'https://api.sandbox.orcid.org/';
    public const ORCID_API_SCOPE_PUBLIC = '/authenticate';
    public const ORCID_API_SCOPE_MEMBER = '/activities/update';

    private $plugin;
    private $contextId;
    private $orcidConfiguration;
    private $httpClient;

    public function __construct($plugin, $contextId, ?\GuzzleHttp\ClientInterface $httpClient = null)
    {
        $this->plugin = $plugin;
        $this->contextId = $contextId;
        $this->httpClient = $httpClient;

        $orcidConfiguration = new OrcidConfiguration();
        $this->orcidConfiguration = $orcidConfiguration->getOrcidConfiguration($contextId);
    }

    public function requestOrcid(string $code, array $redirectParams = [], string $page = 'deiaQuestionnaire', string $op = 'orcidVerify')
    {
        if (is_null($this->orcidConfiguration)) {
            return null;
        }

        $httpClient = $this->httpClient ?: \Application::get()->getHttpClient();

        $tokenUrl = $this->getOauthPath() . 'token';
        $requestHeaders = ['Accept' => 'application/json'];
        $requestData = [
            'client_id' => $this->orcidConfiguration['clientId'],
            'client_secret' => $this->orcidConfiguration['clientSecret'],
            'grant_type' => 'authorization_code',
            'code' => $code
        ];

        $requestData['redirect_uri'] = $this->redirectUrl($redirectParams, $page, $op);

        $response = $httpClient->request(
            'POST',
            $tokenUrl,
            [
                'headers' => $requestHeaders,
                'form_params' => $requestData,
            ]
        );

        $responseJson = json_decode($response->getBody(), true);
        return $responseJson['orcid'] ?? null;
    }

    public function buildOAuthUrl($redirectParams, string $page = 'deiaQuestionnaire', string $op = 'orcidVerify', ?string $state = null)
    {
        if (is_null($this->orcidConfiguration)) {
            return '';
        }

        $request = \Application::get()->getRequest();

        if ($this->isMemberApiEnabled($this->contextId)) {
            $scope = self::ORCID_API_SCOPE_MEMBER;
        } else {
            $scope = self::ORCID_API_SCOPE_PUBLIC;
        }

        $redirectUrl = $this->redirectUrl($redirectParams, $page, $op);

        if ($state === null && $page === 'deiaQuestionnaire') {
            $state = bin2hex(random_bytes(32));
            $request->getSession()->setSessionVar(self::OAUTH_SESSION_KEY, [
                'stateHash' => hash('sha256', $state),
                'authorId' => (int) $redirectParams['authorId'],
                'encryptedAuthorToken' => (new DataEncryption())->encryptString($redirectParams['authorToken']),
                'contextId' => $this->contextId,
                'expiresAt' => \Carbon\Carbon::now()->addMinutes(10)->timestamp,
            ]);
        }

        return $this->getOauthPath() . 'authorize?' . http_build_query(
            array(
                'client_id' => $this->orcidConfiguration['clientId'],
                'response_type' => 'code',
                'scope' => $scope,
                'redirect_uri' => $redirectUrl,
                'state' => $state)
        );
    }

    public function consumeOAuthState($state): ?array
    {
        if (!is_string($state) || !preg_match('/^[a-f0-9]{64}$/D', $state)) {
            return null;
        }

        $session = \Application::get()->getRequest()->getSession();
        $pending = $session->getSessionVar(self::OAUTH_SESSION_KEY);
        if (!is_array($pending)
            || ($pending['contextId'] ?? null) !== $this->contextId
            || !isset($pending['stateHash'], $pending['authorId'], $pending['encryptedAuthorToken'])
            || !hash_equals($pending['stateHash'], hash('sha256', $state))) {
            return null;
        }

        $session->unsetSessionVar(self::OAUTH_SESSION_KEY);
        if (($pending['expiresAt'] ?? 0) <= \Carbon\Carbon::now()->timestamp) {
            return null;
        }

        try {
            $authorToken = (new DataEncryption())->decryptString($pending['encryptedAuthorToken']);
        } catch (\Exception $exception) {
            return null;
        }

        return ['authorId' => $pending['authorId'], 'authorToken' => $authorToken];
    }

    private function redirectUrl(array $params, string $page, string $op): string
    {
        $request = \Application::get()->getRequest();
        $callbackParams = $page === 'deiaQuestionnaire' ? [] : $params;
        return $request->getDispatcher()->url($request, ROUTE_PAGE, null, $page, $op, null, $callbackParams);
    }

    private function isMemberApiEnabled()
    {
        $apiUrl = $this->orcidConfiguration['apiPath'];
        return ($apiUrl == self::ORCID_API_URL_MEMBER || $apiUrl == self::ORCID_API_URL_MEMBER_SANDBOX);
    }

    private function getOauthPath()
    {
        return $this->getOrcidUrl() . 'oauth/';
    }

    private function getOrcidUrl()
    {
        $apiPath = $this->orcidConfiguration['apiPath'];
        if ($apiPath == self::ORCID_API_URL_PUBLIC || $apiPath == self::ORCID_API_URL_MEMBER) {
            return self::ORCID_URL;
        } else {
            return self::ORCID_URL_SANDBOX;
        }
    }
}
