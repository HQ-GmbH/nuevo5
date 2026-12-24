<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Nuevo5\AdminApi\Webhook;

use Nuevo5\Components\Http\PublicAddress;
use Nuevo5\PluginSdk\Internal\WebhookSignature;
use SensitiveParameter;

/**
 * Sends one message. The target is checked before every request and the connection goes to the checked address
 * ({@see PublicAddress}). No redirects, tight limits for time and size, no name of the shop in the headers.
 */
class WebhookClient
{
    public const USER_AGENT = 'nuevo5-webhooks';

    public const CONNECT_SECONDS = 3;

    public const TOTAL_SECONDS = 10;

    /**
     * Bytes read of the answer; its status is all that counts
     */
    private const MAX_ANSWER = 4096;

    private const MAX_HEADERS = 16384;

    /**
     * Numbers of curl for a failed handshake or a certificate that is not valid
     */
    private const TLS_ERRORS = [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91];

    /**
     * @param int $seconds other limit for tests
     */
    public function __construct(private readonly WebhookTarget $target, private readonly int $seconds = self::TOTAL_SECONDS)
    {
    }

    /**
     * @param list<string> $secrets the current one first
     */
    public function send(string $url, string $id, string $body, #[SensitiveParameter] array $secrets): WebhookResult
    {
        $started = hrtime(true);
        $address = $this->target->check($url);
        if (\is_string($address)) {
            return new WebhookResult(null, self::since($started), $address);
        }
        $time = time();
        $read = 0;
        $headers = 0;
        $handle = curl_init();
        curl_setopt_array($handle, PublicAddress::connectTo($address['ip'], $address['port']) + [
            \CURLOPT_URL => $url,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTP | \CURLPROTO_HTTPS,
            \CURLOPT_POST => true,
            \CURLOPT_POSTFIELDS => $body,
            \CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                WebhookSignature::HEADER_ID . ': ' . $id,
                WebhookSignature::HEADER_TIME . ': ' . $time,
                WebhookSignature::HEADER_SIGNATURE . ': ' . WebhookSignature::sign($id, $time, $body, $secrets),
                // Without this line curl waits for the permission to send a larger body
                'Expect:',
            ],
            \CURLOPT_USERAGENT => self::USER_AGENT,
            \CURLOPT_CONNECTTIMEOUT => self::CONNECT_SECONDS,
            \CURLOPT_TIMEOUT => $this->seconds,
            \CURLOPT_SSL_VERIFYPEER => true,
            \CURLOPT_SSL_VERIFYHOST => 2,
            \CURLOPT_SSLVERSION => \CURL_SSLVERSION_TLSv1_2,
            \CURLOPT_NOSIGNAL => true,
            \CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                $headers += \strlen($line);

                return $headers > self::MAX_HEADERS ? -1 : \strlen($line);
            },
            \CURLOPT_WRITEFUNCTION => static function ($handle, string $data) use (&$read): int {
                $read += \strlen($data);

                return $read > self::MAX_ANSWER ? -1 : \strlen($data);
            },
        ]);
        curl_exec($handle);
        $error = curl_errno($handle);
        $status = (int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);
        $milliseconds = self::since($started);

        // A write error is the end of a long answer
        if ($status > 0 && ($error === 0 || ($error === \CURLE_WRITE_ERROR && $read > self::MAX_ANSWER))) {
            return WebhookResult::ofStatus($status, $milliseconds);
        }

        return new WebhookResult(null, $milliseconds, match (true) {
            $error === \CURLE_OPERATION_TIMEOUTED => 'timeout',
            \in_array($error, self::TLS_ERRORS, true) => 'tls',
            default => 'connection',
        });
    }

    private static function since(int $started): int
    {
        return intdiv(hrtime(true) - $started, 1000000);
    }
}
