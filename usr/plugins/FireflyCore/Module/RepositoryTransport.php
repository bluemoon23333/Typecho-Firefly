<?php
namespace TypechoPlugin\FireflyCore\Module;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class RepositoryTransport
{
    public static function fetch(string $repository, string $etag): array
    {
        if (!function_exists('curl_init')) return [0,[],null];
        $url = 'https://api.github.com/repos/'.implode('/',array_map('rawurlencode',explode('/',$repository)));
        $requestHeaders = ['Accept: application/vnd.github+json','X-GitHub-Api-Version: 2022-11-28'];
        $token = getenv('FIREFLY_GITHUB_TOKEN');
        if (is_string($token) && preg_match('/^[A-Za-z0-9_-]{1,255}$/D',$token)) {
            $requestHeaders[] = 'Authorization: Bearer '.$token;
        }
        if (self::validEtag($etag)) $requestHeaders[] = 'If-None-Match: '.$etag;
        $body = '';
        $headers = [];
        $client = curl_init($url);
        if (!$client) return [0,[],null];
        curl_setopt_array($client,[
            CURLOPT_HTTPHEADER=>$requestHeaders,CURLOPT_USERAGENT=>'Firefly-Typecho',
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT_MS=>1200,CURLOPT_TIMEOUT_MS=>2800,
            CURLOPT_HEADERFUNCTION=>static function ($connection,string $line) use (&$headers): int {
                $split = explode(':',$line,2);
                if (count($split)===2) {
                    $key = strtolower(trim($split[0]));
                    if (in_array($key,['etag','retry-after','x-ratelimit-remaining','x-ratelimit-reset'],true)) {
                        $headers[$key] = trim($split[1]);
                    }
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION=>static function ($connection,string $chunk) use (&$body): int {
                if (strlen($body)+strlen($chunk)>65536) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        try {
            if (curl_exec($client)===false) return [0,[],null];
            return [(int)curl_getinfo($client,CURLINFO_RESPONSE_CODE),$headers,json_decode($body,true,16)];
        } finally {
            curl_close($client);
        }
    }

    public static function validEtag(string $etag): bool
    {
        return preg_match('/^(?:W\/)?"[a-zA-Z0-9_-]{1,120}"$/D',$etag)===1;
    }
}
