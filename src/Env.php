<?php

namespace The;

/**
 * Settings from a .env file, so no settings file is PHP code.
 *
 * Each line is KEY=value. A key is the name of a constant the framework reads, in any case:
 * HOST, SSLHOST, DBHOST, DBNAME, DBUSER, DBPWD, DBPORT, DBDRIVER, SAMESITE, HTTPONLY, SECURE,
 * CORS, CORS_ORIGINS, or a project's own. Each becomes a lower-case constant (DBHOST -> dbhost),
 * the same names env.php used to define. A constant that is already defined is kept.
 *
 *   # comment
 *   DBPWD="secret with spaces # and a hash"   double quotes: backslash escapes (\" \\ \n)
 *   HOST='example.com'                        single quotes: taken as written
 *   SECURE=true                               unquoted true / false become booleans
 *   export DBNAME=app                         an "export " prefix is allowed
 *
 * Load it before anything reads the constants (the Route, Sessions and DB classes do):
 *   require __DIR__ . '/vendor/autoload.php';
 *   \The\Env::load(dirname(__DIR__) . '/.env', __DIR__ . '/.env') or exit('No .env file');
 * Keep the file outside the web root, or block it in .htaccess.
 */
class Env
{
    /**
     * Loads the first of the files that exists and can be read.
     * Returns its path, or null when none was found. Nothing is defined then.
     */
    public static function load(string ...$files): ?string
    {
        foreach ($files as $file) {
            if ($file !== '' && is_file($file) && is_readable($file)) {
                self::define(self::parse((string) file_get_contents($file)));
                return $file;
            }
        }
        return null;
    }

    /** Defines a lower-case constant for each key that is not defined yet, in any case. */
    public static function define(array $values): void
    {
        foreach ($values as $key => $value) {
            $name = strtolower($key);
            if (!defined($name) && !defined(strtoupper($key))) {
                define($name, $value);
            }
        }
    }

    /**
     * @return array<string,string|bool> keys in upper case. Lines that cannot be read are
     * reported with error_log by line number (never with their value) and skipped.
     */
    public static function parse(string $text): array
    {
        $out = [];
        if (str_starts_with($text, "\u{FEFF}")) {
            $text = substr($text, 3);
        }
        foreach (preg_split('/\R/', $text) as $n => $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }
            $eq = strpos($line, '=');
            $key = $eq === false ? '' : trim(substr($line, 0, $eq));
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                error_log('.env line ' . ($n + 1) . ' is not KEY=value');
                continue;
            }
            $raw = trim(substr($line, $eq + 1));
            $quote = $raw[0] ?? '';
            if ($quote === '"' && preg_match('/^"((?:[^"\\\\]|\\\\.)*)"\s*(#.*)?$/', $raw, $m)) {
                $value = stripcslashes($m[1]);
            } elseif ($quote === "'" && preg_match("/^'([^']*)'\s*(#.*)?$/", $raw, $m)) {
                $value = $m[1];
            } elseif ($quote === '"' || $quote === "'") {
                error_log('.env line ' . ($n + 1) . ' has an unclosed quote');
                continue;
            } else {
                $value = rtrim((string) preg_replace('/(^|\s)#.*$/', '', $raw));
                $lower = strtolower($value);
                if ($lower === 'true' || $lower === 'false') {
                    $value = $lower === 'true';
                }
            }
            $out[strtoupper($key)] = $value;
        }
        return $out;
    }
}
