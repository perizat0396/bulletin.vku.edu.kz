<?php

/**
 * @file plugins/generic/vestnikRules/PrecheckClient.php
 *
 * HTTP-клиент контейнера автопроверки. Секрет берётся из config.inc.php, секция
 * [vestnik], и нигде не сохраняется и не пишется в журнал.
 */

namespace APP\plugins\generic\vestnikRules;

use APP\core\Application;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use PKP\config\Config;

class PrecheckClient implements CheckerApi
{
    private string $url;
    private string $secret;

    public function __construct(private ?ClientInterface $http = null, ?string $url = null, ?string $secret = null)
    {
        $this->url = rtrim($url ?? (string) (Config::getVar('vestnik', 'checker_url') ?: 'http://checker:8000'), '/');
        $this->secret = $secret ?? (string) Config::getVar('vestnik', 'checker_secret');
    }

    private function http(): ClientInterface
    {
        return $this->http ??= Application::get()->getHttpClient();
    }

    public function submit(string $filePath, array $meta): string
    {
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new PrecheckUnavailable('file is not readable');
        }
        try {
            $response = $this->http()->request('POST', $this->url . '/checks', [
                'headers' => ['X-Checker-Secret' => $this->secret],
                'multipart' => [
                    ['name' => 'file', 'contents' => $handle, 'filename' => 'article.docx'],
                    ['name' => 'meta', 'contents' => json_encode($meta, JSON_UNESCAPED_UNICODE)],
                ],
                'timeout' => 30,
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            throw new PrecheckUnavailable('checker is unreachable');
        }
        $body = json_decode((string) $response->getBody(), true);
        if ($response->getStatusCode() !== 202 || empty($body['id'])) {
            throw new PrecheckUnavailable('checker answered ' . $response->getStatusCode());
        }
        return (string) $body['id'];
    }

    public function fetch(string $checkId): array
    {
        try {
            $response = $this->http()->request('GET', $this->url . '/checks/' . rawurlencode($checkId), [
                'headers' => ['X-Checker-Secret' => $this->secret],
                'timeout' => 15,
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            throw new PrecheckUnavailable('checker is unreachable');
        }
        $body = json_decode((string) $response->getBody(), true);
        if ($response->getStatusCode() !== 200 || !is_array($body) || !isset($body['state'])) {
            throw new PrecheckUnavailable('checker answered ' . $response->getStatusCode());
        }
        return ['state' => (string) $body['state'], 'report' => $body['report'] ?? null];
    }
}
