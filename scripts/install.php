<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("This installer must be run from the command line.\n"); }
if (!in_array('--fresh', $argv, true)) {
    fwrite(STDERR, "Refusing to reset data without --fresh.\nReview database/schema.sql, back up first, then run: php scripts/install.php --fresh\n");
    exit(2);
}
require_once dirname(__DIR__) . '/config/config.php';
$config = require BASE_PATH . '/config/database.php';
$name = $config['name'];
if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) { fwrite(STDERR, "DB_NAME may contain only letters, numbers, and underscores.\n"); exit(2); }
$adminUser = getenv('DB_ADMIN_USER') ?: $config['user'];
$adminPass = getenv('DB_ADMIN_PASS');
if ($adminPass === false) $adminPass = $config['pass'];
$dsn = $config['socket'] !== ''
    ? sprintf('mysql:unix_socket=%s;charset=%s', $config['socket'], $config['charset'])
    : sprintf('mysql:host=%s;port=%s;charset=%s', $config['host'], $config['port'], $config['charset']);
try {
    $pdo = new PDO($dsn, $adminUser, $adminPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $schema = file_get_contents(BASE_PATH . '/database/schema.sql');
    if ($schema === false) throw new RuntimeException('Could not read database/schema.sql.');
    $schema = str_replace('campus_recruitment', $name, $schema);
    $buffer = '';
    $statements = 0;
    foreach (preg_split('/\R/', $schema) ?: [] as $line) {
        $buffer .= $line . "\n";
        if (preg_match('/;\s*$/', $line)) {
            $statement = trim($buffer);
            if ($statement !== '') $pdo->exec($statement);
            $buffer = '';
            $statements++;
        }
    }
    if (trim($buffer) !== '') throw new RuntimeException('The schema ended with an incomplete SQL statement.');
    $verify = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?');
    $verify->execute([$name]);
    $tables = (int) $verify->fetchColumn();
    if ($tables !== 15) throw new RuntimeException('Expected 15 tables after installation; found ' . $tables . '.');
    $resumePath = STORAGE_PATH . '/resumes';
    if (!is_dir($resumePath)) mkdir($resumePath, 0775, true);
    foreach (glob($resumePath . '/*.pdf') ?: [] as $oldFile) unlink($oldFile);
    $resumeSize = $pdo->prepare('UPDATE resumes SET size_bytes = ? WHERE stored_name = ?');
    foreach (glob(BASE_PATH . '/database/seed-resumes/*.pdf') ?: [] as $seedFile) {
        $destination = $resumePath . '/' . basename($seedFile);
        if (!copy($seedFile, $destination)) throw new RuntimeException('Could not copy demo resume ' . basename($seedFile));
        $resumeSize->execute([filesize($destination), basename($seedFile)]);
    }
    echo "CampusConnect demo installed in `{$name}`: {$tables} tables, {$statements} SQL statements.\n";
    echo "Configure DB_USER/DB_PASS with a least-privilege user, then open public/index.php.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Installation failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
