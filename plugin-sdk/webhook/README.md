<!-- SPDX-License-Identifier: MIT -->
# Webhooks prüfen

`WebhookSignature.php` prüft beim Empfänger, ob eine Nachricht wirklich vom Shop kommt. Eine Datei ohne Abhängigkeiten, ab PHP 8.1; unter der MIT-Lizenz frei zu kopieren.

```php
<?php

require __DIR__ . '/WebhookSignature.php';

$body = (string) file_get_contents('php://input');
$id = $_SERVER['HTTP_WEBHOOK_ID'] ?? '';

if (!WebhookSignature::verify(
    $body,
    $id,
    $_SERVER['HTTP_WEBHOOK_TIMESTAMP'] ?? '',
    $_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '',
    (string) getenv('WEBHOOK_SECRET')
)) {
    http_response_code(401);
    exit;
}

$message = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
// 1. $id mindestens 30 Tage merken und schon bekannte überspringen: Eine Nachricht kann mehrfach ankommen.
// 2. $message in eine Warteschlange legen und sofort antworten, der Shop wartet höchstens 10 Sekunden.
http_response_code(204);
```

Andere Sprachen: Das Format ist „Standard Webhooks“. HMAC-SHA256 über `<webhook-id>.<webhook-timestamp>.<Text der Anfrage>`, Schlüssel ist der Base64-Teil des Geheimnisses nach `whsec_`, verglichen wird mit jedem Eintrag `v1,<Base64>` der Kopfzeile `webhook-signature`, in gleichbleibender Zeit.

Testwerte:

| Angabe | Wert |
|---|---|
| Geheimnis | `whsec_MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=` |
| `webhook-id` | `msg_1` |
| `webhook-timestamp` | `1800000000` |
| Text | `{"type":"webhook.test"}` |
| `webhook-signature` | `v1,+S5oO3XCX2jlyhi85/HFNQydatM+v2rdO5hZe3Y+C1Y=` |
