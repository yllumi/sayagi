<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\app\middleware;

use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;
use Yllumi\Sayagi\libraries\Cms\ApiKeyManager;
use Yllumi\Sayagi\libraries\Cms\CmsApiException;

/**
 * Authenticates REST API requests with a per-client API key and applies CORS.
 *
 * The resolved client is stored on $request->cmsClient for the controller.
 */
class CmsApiMiddleware implements MiddlewareInterface
{
    public function process(Request $request, callable $handler): Response
    {
        $cors = $this->corsHeaders();

        if (strtoupper($request->method()) === 'OPTIONS') {
            return response('', 204, $cors);
        }

        // The OpenAPI document is public so frontend teams can generate clients.
        if (strtoupper($request->method()) === 'GET'
            && str_ends_with(rtrim($request->path(), '/'), '/openapi.json')) {
            return $handler($request)->withHeaders($cors);
        }

        try {
            $client = (new ApiKeyManager())->authenticate($this->extractKey($request));
            $request->cmsClient = $client;
        } catch (CmsApiException $e) {
            return json([
                'success' => false,
                'error'   => $e->errorCode(),
                'message' => $e->getMessage(),
            ])->withStatus($e->status())->withHeaders($cors);
        } catch (\Throwable $e) {
            return json([
                'success' => false,
                'error'   => 'server_error',
                'message' => 'API key tidak dapat diverifikasi.',
            ])->withStatus(500)->withHeaders($cors);
        }

        return $handler($request)->withHeaders($cors);
    }

    private function extractKey(Request $request): string
    {
        $key = (string) $request->header('x-api-key', '');
        if ($key !== '') {
            return trim($key);
        }

        $authorization = (string) $request->header('authorization', '');
        if ($authorization !== '' && stripos($authorization, 'bearer ') === 0) {
            return trim(substr($authorization, 7));
        }

        return trim((string) $request->get('api_key', ''));
    }

    /**
     * @return array<string,string>
     */
    private function corsHeaders(): array
    {
        $origin = (string) config('plugin.yllumi.sayagi.app.cms.cors_origin', '*');

        return [
            'Access-Control-Allow-Origin'  => $origin,
            'Access-Control-Allow-Methods' => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-API-Key',
            'Access-Control-Max-Age'       => '86400',
        ];
    }
}
