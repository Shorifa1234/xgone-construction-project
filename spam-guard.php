<?php
/**
 * Spam guard for the demo request form (copied from ../xgtech-contact-spam-guard).
 * The honeypot field "website" is already in index.php, so spam_guard_fields() only adds the signed timestamp.
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
// Secret for signing the timestamp. Set SPAM_GUARD_SECRET in config.php to override;
// otherwise it is derived from the admin password hash, which is already private.
if (!defined('SPAM_GUARD_SECRET')) {
    define('SPAM_GUARD_SECRET', hash('sha256', 'spam-guard|' . (defined('ADMIN_PASSWORD_HASH') ? ADMIN_PASSWORD_HASH : __DIR__)));
}

const SPAM_GUARD_MIN_SECONDS = 3;        // real people need longer than this
const SPAM_GUARD_MAX_AGE     = 86400;    // form older than a day is rejected
const SPAM_GUARD_RATE_LIMIT  = 3;        // submissions per IP ...
const SPAM_GUARD_RATE_WINDOW = 600;      // ... per 10 minutes

/** Hidden honeypot field + signed timestamp. Call inside the <form>. */
function spam_guard_fields(): void
{
    $t   = time();
    $sig = hash_hmac('sha256', (string) $t, SPAM_GUARD_SECRET);
    echo '<input type="hidden" name="form_t" value="' . $t . '">'
       . '<input type="hidden" name="form_s" value="' . $sig . '">';
}

/** True when the submission looks automated. Logs the reason to the PHP error log. */
function spam_guard_is_bot(array $post): bool
{
    $reason = spam_guard_reason($post, true);
    if ($reason !== null) {
        error_log('[spam-guard] blocked: ' . $reason . ' | ip=' . ($_SERVER['REMOTE_ADDR'] ?? '?'));
        return true;
    }
    return false;
}

/** Returns why a submission is spam, or null if it looks human. */
function spam_guard_reason(array $post, bool $checkTokenAndRate = true): ?string
{
    $name    = trim((string) ($post['name'] ?? ''));
    $email   = trim((string) ($post['email'] ?? ''));
    $company = trim((string) ($post['company'] ?? $post['topic'] ?? ''));
    $message = trim((string) ($post['massage'] ?? $post['message'] ?? ''));

    // 1. Honeypot: hidden from people, bots fill every field.
    if (trim((string) ($post['website'] ?? '')) !== '') {
        return 'honeypot filled';
    }

    // 2. Signed timestamp: missing, forged, too fast or too old.
    if ($checkTokenAndRate) {
        $t = (string) ($post['form_t'] ?? '');
        $s = (string) ($post['form_s'] ?? '');
        if ($t === '' || !ctype_digit($t)
            || !hash_equals(hash_hmac('sha256', $t, SPAM_GUARD_SECRET), $s)) {
            return 'missing or invalid form token';
        }
        $age = time() - (int) $t;
        if ($age < SPAM_GUARD_MIN_SECONDS) return 'submitted too fast';
        if ($age > SPAM_GUARD_MAX_AGE)     return 'form too old';
    }

    // 3. Email must be valid; Gmail addresses stuffed with dots are a bot pattern.
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'invalid email';
    }
    [$local, $domain] = explode('@', strtolower($email), 2);
    if (in_array($domain, ['gmail.com', 'googlemail.com'], true) && substr_count($local, '.') >= 3) {
        return 'dotted gmail address';
    }

    // 4. Message that is one long random token, e.g. "FEkZtcAikTezHnKPthvCl".
    if (spam_guard_is_random_token($message)) {
        return 'gibberish message';
    }

    // 5. Name or company made of random letters, e.g. "Zmod Ddykxwo", "Hsrcdda LLC".
    if (spam_guard_is_gibberish_text($name)) {
        return 'gibberish name';
    }
    if ($company !== '' && spam_guard_is_gibberish_text($company)) {
        return 'gibberish company';
    }

    // 6. Link spam.
    if (preg_match_all('~https?://|www\.~i', $message) > 2) {
        return 'too many links';
    }

    // 7. Rate limit per IP.
    if ($checkTokenAndRate && spam_guard_rate_limited($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
        return 'rate limited';
    }

    return null;
}

/** A single word of 12+ letters with no spaces and random upper/lower case. */
function spam_guard_is_random_token(string $text): bool
{
    if ($text === '' || preg_match('/\s/', $text)) {
        return false;
    }
    if (!preg_match('/^[A-Za-z]{12,}$/', $text)) {
        return false;
    }
    // Count switches between upper and lower case after the first letter.
    $switches = 0;
    for ($i = 2, $n = strlen($text); $i < $n; $i++) {
        if (ctype_upper($text[$i]) !== ctype_upper($text[$i - 1])) $switches++;
    }
    return $switches >= 4;
}

/** True when most words look like random letters (no vowels, long consonant runs, odd capitals). */
function spam_guard_is_gibberish_text(string $text): bool
{
    $ignore = ['ltd', 'llc', 'plc', 'inc', 'co', 'uk', 'and', 'the', 'of', 'mr', 'mrs', 'ms', 'dr'];
    $words  = preg_split('/[^A-Za-z]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $words  = array_values(array_filter($words, fn($w) => !in_array(strtolower($w), $ignore, true)));
    if (!$words) {
        return false;
    }
    $bad = 0;
    foreach ($words as $w) {
        $lw = strtolower($w);
        $noVowel     = strlen($w) >= 4 && !preg_match('/[aeiouy]/', $lw);
        $consonants  = preg_match('/[bcdfghjklmnpqrstvwxz]{5,}/', $lw);       // "rcdd", "dkxw"
        $doubleStart = preg_match('/^([a-z])\1/', $lw);                        // "Ddykxwo"
        $oddCaps     = preg_match('/[a-z][A-Z]/', $w) && preg_match('/[A-Z].*[A-Z].*[A-Z]/', $w);
        if ($noVowel || $consonants || $doubleStart || $oddCaps) $bad++;
    }
    return $bad >= 1 && $bad * 2 >= count($words);
}

/** Simple file-based counter: more than SPAM_GUARD_RATE_LIMIT posts per window from one IP. */
function spam_guard_rate_limited(string $ip): bool
{
    $file = sys_get_temp_dir() . '/xgone_demo_' . md5($ip);
    $now  = time();
    $hits = [];
    if (is_file($file)) {
        $hits = array_filter(
            array_map('intval', explode(',', (string) file_get_contents($file))),
            fn($t) => $t > $now - SPAM_GUARD_RATE_WINDOW
        );
    }
    $hits[] = $now;
    @file_put_contents($file, implode(',', $hits), LOCK_EX);
    return count($hits) > SPAM_GUARD_RATE_LIMIT;
}
