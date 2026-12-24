<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

/**
 * Checks messages a nuevo5 shop sends to a webhook. One file without dependencies, PHP 8.1 or newer: copy it into the
 * receiving system. Guide: README.md next to this file.
 */
final class WebhookSignature
{
    /**
     * Seconds the time of a message may differ from that of the receiver
     */
    public const TOLERANCE = 300;

    /**
     * @param string   $body      body of the request exactly as received, e.g. file_get_contents('php://input')
     * @param string   $id        header "webhook-id"; process every id only once, a message can arrive several times
     * @param string   $timestamp header "webhook-timestamp"
     * @param string   $signature header "webhook-signature"
     * @param string   $secret    secret of the webhook, "whsec_…"
     * @param int|null $now       for tests
     */
    public static function verify(string $body, string $id, string $timestamp, string $signature, string $secret, ?int $now = null): bool
    {
        $key = str_starts_with($secret, 'whsec_') ? base64_decode(substr($secret, 6), true) : false;
        if ($key === false || $key === '') {
            throw new InvalidArgumentException('The secret must start with "whsec_".');
        }
        if ($id === '' || preg_match('/^[0-9]{1,12}$/D', $timestamp) !== 1 || abs(($now ?? time()) - (int) $timestamp) > self::TOLERANCE) {
            return false;
        }
        $expected = 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true));

        // After a new secret was made there are two signatures for a day
        $valid = false;
        foreach (explode(' ', $signature, 10) as $candidate) {
            $valid = hash_equals($expected, $candidate) || $valid;
        }

        return $valid;
    }
}
