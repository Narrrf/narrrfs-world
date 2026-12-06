<?php
declare(strict_types=1);

/** Decode a Solana public key without requiring GMP or BCMath. */
function holder_proof_decode_base58(string $text): ?string
{
    $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    if ($text === '' || strlen($text) > 44) return null;
    $bytes = [0];
    foreach (str_split($text) as $character) {
        $carry = strpos($alphabet, $character);
        if ($carry === false) return null;
        foreach ($bytes as $index => $byte) {
            $carry += $byte * 58;
            $bytes[$index] = $carry & 255;
            $carry >>= 8;
        }
        while ($carry > 0) { $bytes[] = $carry & 255; $carry >>= 8; }
    }
    $leading = strspn($text, '1');
    while (count($bytes) > 1 && end($bytes) === 0) array_pop($bytes);
    if (count($bytes) === 1 && $bytes[0] === 0) $bytes = [];
    return str_repeat("\0", $leading) . implode('', array_map('chr', array_reverse($bytes)));
}

/** Verify the exact UTF-8 bytes signed by the wallet; fail closed if unavailable. */
function holder_proof_verify_message(string $wallet, string $message, string $signatureHex): bool
{
    if (!function_exists('sodium_crypto_sign_verify_detached') || $message === '' || strlen($message) > 2048) return false;
    if (!preg_match('/\A[0-9a-fA-F]{128}\z/D', $signatureHex)) return false;
    $key = holder_proof_decode_base58($wallet);
    if ($key === null || strlen($key) !== 32) return false;
    $signature = hex2bin($signatureHex);
    return $signature !== false && sodium_crypto_sign_verify_detached($signature, $message, $key);
}

/** Create a session-bound, expiring proof request; caller persists the session. */
function holder_proof_issue(array &$session, string $userId, string $wallet, int $now): string
{
    if (!preg_match('/\A[0-9]{17,20}\z/D', $userId) || strlen(holder_proof_decode_base58($wallet) ?? '') !== 32) throw new InvalidArgumentException('invalid_proof_identity');
    $nonce = bin2hex(random_bytes(32));
    $message = "Narrrfs World wallet verification\nDiscord: $userId\nWallet: $wallet\nNonce: $nonce\nExpires: " . ($now + 300);
    $session['holder_wallet_proof_v1'] = ['user' => $userId, 'wallet' => $wallet, 'message' => $message, 'expires' => $now + 300];
    return $message;
}

/** Consume a challenge once, including on failure, to prevent proof replay. */
function holder_proof_consume(array &$session, string $userId, string $wallet, string $message, string $signatureHex, int $now): bool
{
    $challenge = $session['holder_wallet_proof_v1'] ?? null;
    unset($session['holder_wallet_proof_v1']);
    if (!is_array($challenge) || !isset($challenge['user'], $challenge['wallet'], $challenge['message'], $challenge['expires'])) return false;
    if ($now >= $challenge['expires'] || !hash_equals($challenge['user'], $userId) || !hash_equals($challenge['wallet'], $wallet) || !hash_equals($challenge['message'], $message)) return false;
    return holder_proof_verify_message($wallet, $message, $signatureHex);
}
