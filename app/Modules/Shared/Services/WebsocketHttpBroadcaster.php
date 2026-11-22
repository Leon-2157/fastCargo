<?php

namespace App\Modules\Shared\Services;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\Broadcasters\UsePusherChannelConventions;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

// Native Pusher-protocol HTTP REST broadcaster replacing pusher/pusher-php-server when absent.
class WebsocketHttpBroadcaster extends Broadcaster
{
    use UsePusherChannelConventions;

    private string $key;

    private string $secret;

    private string $appId;

    private string $scheme;

    private string $host;

    private string $port;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(array $config)
    {
        $options = (array) ($config['options'] ?? []);
        $this->key = (string) ($config['key'] ?? '');
        $this->secret = (string) ($config['secret'] ?? '');
        $this->appId = (string) ($config['app_id'] ?? '');
        $this->scheme = (string) ($options['scheme'] ?? 'http');
        $this->host = (string) ($options['host'] ?? '127.0.0.1');
        $this->port = (string) ($options['port'] ?? '6001');
    }

    public function auth($request)
    {
        $channelName = $this->normalizeChannelName((string) $request->channel_name);
        $user = $this->retrieveUser($request, $channelName);

        if (empty($request->channel_name) || ($this->isGuardedChannel((string) $request->channel_name) && ! $user)) {
            throw new AccessDeniedHttpException;
        }

        return parent::verifyUserCanAccessChannel($request, $channelName);
    }

    public function validAuthenticationResponse($request, $result)
    {
        $socketId = (string) $request->socket_id;
        $channelName = (string) $request->channel_name;

        if (Str::startsWith($channelName, 'private-')) {
            $sig = hash_hmac('sha256', "{$socketId}:{$channelName}", $this->secret);

            return ['auth' => "{$this->key}:{$sig}"];
        }

        $channelData = is_string($result) ? $result : json_encode($result, JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha256', "{$socketId}:{$channelName}:{$channelData}", $this->secret);

        return [
            'auth' => "{$this->key}:{$sig}",
            'channel_data' => $channelData,
        ];
    }

    /**
     * @param  array<int, mixed>  $channels
     * @param  string  $event
     * @param  array<string, mixed>  $payload
     */
    public function broadcast(array $channels, $event, array $payload = []): void
    {
        $formattedChannels = $this->formatChannels($channels);
        if ($formattedChannels === [] || $this->appId === '' || $this->key === '' || $this->secret === '') {
            return;
        }

        $socketId = Arr::pull($payload, 'socket');
        $bodyArray = [
            'name' => (string) $event,
            'channels' => array_values($formattedChannels),
            'data' => json_encode($payload, JSON_THROW_ON_ERROR),
        ];

        if ($socketId !== null && $socketId !== '') {
            $bodyArray['socket_id'] = (string) $socketId;
        }

        $body = json_encode($bodyArray, JSON_THROW_ON_ERROR);
        $path = "/apps/{$this->appId}/events";

        $queryParams = [
            'auth_key' => $this->key,
            'auth_timestamp' => (string) time(),
            'auth_version' => '1.0',
            'body_md5' => md5($body),
        ];
        ksort($queryParams);

        $canonicalQuery = http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);
        $signature = hash_hmac('sha256', "POST\n{$path}\n{$canonicalQuery}", $this->secret);
        $queryParams['auth_signature'] = $signature;

        $portSegment = $this->port !== '' ? ":{$this->port}" : '';
        $url = "{$this->scheme}://{$this->host}{$portSegment}{$path}?".http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);

        $response = Http::withBody($body, 'application/json')
            ->timeout(3)
            ->post($url);

        if ($response->failed()) {
            throw new BroadcastException("WebSocket broadcast failed with status {$response->status()}: {$response->body()}");
        }
    }
}
