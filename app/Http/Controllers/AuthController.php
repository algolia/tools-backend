<?php

namespace App\Http\Controllers;

use App\UserPermissions;
use Illuminate\Http\Request;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use Monolog\Logger;

class AuthController
{
    public function algoliaLoginCallback(Request $request)
    {
        /** @var \League\OAuth2\Client\Provider\GenericProvider $provider */
        $provider = \App::make('oauth_provider');

        try {
            $accessToken = $provider->getAccessToken('authorization_code', [
                'code' => $request->query->get('code'),
            ]);

            $request->session()->put('accessToken', $accessToken);
        } catch (IdentityProviderException $e) {
            dd('Error while connecting to Algolia');
        }

        if ($request->isJson()) {
            return $this->currentUser($request);
        }

        $redirectTo = $request->session()->get('redirect_to');

        if ($redirectTo && strpos($redirectTo, env('VUE_APP_METAPARAMS_FRONTEND_ENDPOINT')) === 0) {
            return redirect($redirectTo);
        }

        return back();
    }

    private function getIp(Request $request)
    {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? false;

        if (!$ip) {
            if (env('APP_ENV') === 'local') {
                $ip = file_get_contents('https://api.ipify.org');
            } else {
                $ip = $request->ip();
            }
        }

        return $ip;
    }

    public function currentUser(Request $request)
    {
        $token = $request->session()->get('accessToken');
        $userPermissions = new UserPermissions($token);
        $userInfo = ['user' => ['email' => $userPermissions->getEmail()]];

        $ip = $this->getIp($request);

        $signature = env('ENGINE_SIGNATURE');

        if ($userPermissions->isAlgoliaEmployee() && $signature) {
            $userInfo['signature'] = $ip.$signature;
        }

        $imageProxySigningKey = env('IMAGE_PROXY_SIGNING_KEY');
        $imageProxySigningSalt = env('IMAGE_PROXY_SIGNING_SALT');
        $imageProxyBaseUrl = env('IMAGE_PROXY_BASE_URL');

        if ($imageProxySigningKey && $imageProxySigningSalt && $imageProxyBaseUrl) {
            $userInfo['imageProxy'] = [
                'signingKey' => $imageProxySigningKey,
                'signingSalt' => $imageProxySigningSalt,
                'baseUrl' => $imageProxyBaseUrl,
            ];
        }

        return $userInfo;
    }

    public function getSignature($appId, Request $request)
    {
        $secret = env('ENGINE_SIGNATURE');

        return [
            'signature' => $secret ? hash('sha256', $appId.$this->getIp($request).$secret) : null,
        ];
    }

    public function getAppsCredentials() {
        return [
            'appId' => env('ALGOLIA_APPLICATIONS_APP_ID'),
            'apiKey' => env('ALGOLIA_APPLICATIONS_API_KEY'),
            'indexName' => env('ALGOLIA_APPLICATIONS_INDEX_NAME'),
        ];
    }
}
