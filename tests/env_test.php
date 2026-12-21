<?php
// The .env reader.   php tests/env_test.php   (needs no database)

require __DIR__ . '/../src/Env.php';

use The\Env;

$failed = 0;
function check(string $name, $got, $want): void
{
    global $failed;
    if ($got === $want) {
        echo "ok   $name\n";
    } else {
        $failed++;
        echo "FAIL $name\n     got:  " . json_encode($got) . "\n     want: " . json_encode($want) . "\n";
    }
}
ini_set('error_log', '/dev/null');

$text = "\u{FEFF}# comment\n\nHOST=example.com\nsslhost=.example.com  # cookie domain\n"
    . "DBPWD=\"a b # c \\\" d \\\\ e\"\nDBUSER='it''s'\nDBNAME='x # y' # note\nexport DBPORT=3307\n"
    . "SECURE=true\nHTTPONLY=FALSE\nQUOTED=\"true\"\nEMPTY=\nURL=https://a.b/c#frag\nTAB=\"1\\t2\"\r\n"
    . "bad line\n1BAD=x\nOPEN=\"no end\nSAMESITE=Lax\n";
$v = Env::parse($text);
check('plain value, BOM removed', $v['HOST'] ?? null, 'example.com');
check('key made upper case, comment after a space removed', $v['SSLHOST'] ?? null, '.example.com');
check('double quotes keep # and spaces, \\" and \\\\', $v['DBPWD'] ?? null, 'a b # c " d \\ e');
check('single quotes, then a second quoted part is refused', array_key_exists('DBUSER', $v), false);
check('single quotes keep #, comment after them removed', $v['DBNAME'] ?? null, 'x # y');
check('export prefix', $v['DBPORT'] ?? null, '3307');
check('true is a boolean', $v['SECURE'] ?? null, true);
check('FALSE is a boolean', $v['HTTPONLY'] ?? null, false);
check('"true" in quotes stays text', $v['QUOTED'] ?? null, 'true');
check('empty value', $v['EMPTY'] ?? null, '');
check('# without a space before it is kept', $v['URL'] ?? null, 'https://a.b/c#frag');
check('\\t in double quotes, CRLF line end', $v['TAB'] ?? null, "1\t2");
check('bad lines skipped', [isset($v['BAD']), isset($v['1BAD']), isset($v['OPEN'])], [false, false, false]);
check('line after the bad ones still read', $v['SAMESITE'] ?? null, 'Lax');

define('samesite', 'Strict');
Env::define(['SAMESITE' => 'Lax', 'NEWKEY' => 'n']);
check('a defined constant is kept', samesite, 'Strict');
check('a new key becomes a lower-case constant', defined('newkey') ? newkey : null, 'n');

$dir = sys_get_temp_dir() . '/the_env_' . getmypid();
mkdir($dir);
file_put_contents("$dir/second.env", "DBHOST=db.local\nDBDRIVER=mysql\n");
check('load: first file that exists', Env::load("$dir/missing.env", '', "$dir/second.env"), "$dir/second.env");
check('load: constants defined', [defined('dbhost') ? dbhost : null, defined('dbdriver') ? dbdriver : null], ['db.local', 'mysql']);
check('load: none found', Env::load("$dir/missing.env"), null);
unlink("$dir/second.env");
rmdir($dir);

echo $failed ? "\n$failed failed\n" : "\nall passed\n";
exit($failed ? 1 : 0);
