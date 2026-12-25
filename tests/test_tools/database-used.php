<?php

/**
 * Proves that a run of the unit suite recorded on the server that the environment names.
 *
 * The suite records in sqlite in memory unless `ANALYTICS_TEST_DSN` names a server, and passes
 * either way. A CI job that means to test a server runs this after the suite: it reads how many
 * rows the server has inserted and fails when that is fewer than the suite inserts.
 *
 *     ANALYTICS_TEST_DSN='mysql:host=127.0.0.1;dbname=analytics_test' ANALYTICS_TEST_USER=root php tests/test_tools/database-used.php
 */
$dsn = (string) getenv('ANALYTICS_TEST_DSN');
if (preg_match('/^(mysql|pgsql):.*dbname=(\w+)/', $dsn, $match) !== 1) {
	fwrite(STDERR, "ANALYTICS_TEST_DSN names no MySQL or PostgreSQL database.\n");
	exit(1);
}
$pdo = new PDO($dsn, (string) getenv('ANALYTICS_TEST_USER'), (string) getenv('ANALYTICS_TEST_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($match[1] === 'mysql') {
	$inserted = (int) $pdo->query("SHOW GLOBAL STATUS LIKE 'Com_insert'")->fetchColumn(1);
} else {
	// The statistics of a session reach the table a moment after it ends.
	sleep(2);
	$statement = $pdo->prepare('SELECT tup_inserted FROM pg_stat_database WHERE datname = :name');
	$statement->execute([':name' => $match[2]]);
	$inserted = (int) $statement->fetchColumn();
}
$least = 1000;
echo "Rows inserted on the {$match[1]} server: {$inserted}\n";
if ($inserted < $least) {
	fwrite(STDERR, "Fewer than {$least}: the suite did not record on this server.\n");
	exit(1);
}
