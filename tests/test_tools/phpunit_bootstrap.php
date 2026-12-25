<?php

/**
 * The phpunit bootstrap: Composer's autoloader, the package's error messages and class map (an
 * installing application gets both from extra.prado), and a TApplication on tests/unit/app.
 */

require_once(__DIR__ . '/../../vendor/autoload.php');

// Lets a test construct another TApplication (Prado::setApplication refuses a second one otherwise).
define('PRADO_TEST_RUN', true);

\Prado\Exceptions\TException::addMessageFile(__DIR__ . '/../../config/errorMessages.txt');
\Prado\Prado::registerClassMap(
	json_decode((string) file_get_contents(__DIR__ . '/../../config/classes.json'), true, 512, JSON_THROW_ON_ERROR)
);

$application = new \Prado\TApplication(__DIR__ . '/../unit/app', false);

// The default response module starts an output buffer when it initializes; create it here and
// close that buffer, so phpunit's own output is not captured and no test is flagged for it.
$level = ob_get_level();
$application->getResponse();
while (ob_get_level() > $level) {
	ob_end_flush();
}
