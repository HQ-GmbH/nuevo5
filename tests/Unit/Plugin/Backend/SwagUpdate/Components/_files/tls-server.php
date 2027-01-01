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

/*
 * Local server with a self-signed certificate; DownloadTest gets its address from the output.
 */
$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
if ($key === false) {
    exit(1);
}
$request = openssl_csr_new(['commonName' => '127.0.0.1'], $key, ['digest_alg' => 'sha256']);
$certificate = $request instanceof OpenSSLCertificateSigningRequest ? openssl_csr_sign($request, null, $key, 1, ['digest_alg' => 'sha256']) : false;
if ($certificate === false || !openssl_x509_export($certificate, $certificateText) || !openssl_pkey_export($key, $keyText)) {
    exit(1);
}
$file = $_SERVER['argv'][1];
file_put_contents($file, $certificateText . $keyText);
$server = stream_socket_server('tls://127.0.0.1:0', $code, $message, \STREAM_SERVER_BIND | \STREAM_SERVER_LISTEN, stream_context_create(['ssl' => ['local_cert' => $file]]));
if ($server === false) {
    exit(1);
}
echo stream_socket_get_name($server, false) . "\n";
$end = time() + 60;
while (time() < $end) {
    // A client that does not accept the certificate ends the connection
    $client = @stream_socket_accept($server, 1);
    if ($client === false) {
        continue;
    }
    while (($line = fgets($client)) !== false && trim($line) !== '') {
    }
    fwrite($client, "HTTP/1.1 206 Partial Content\r\nContent-Length: 6\r\nConnection: close\r\n\r\nmarker");
    fclose($client);
}
