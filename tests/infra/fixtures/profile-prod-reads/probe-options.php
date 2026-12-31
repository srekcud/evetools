<?php

declare(strict_types=1);

$source = (string) file_get_contents('/profile/driver.php');
preg_match_all('/^const [A-Z_]+ = .*?;$/ms', $source, $constants);
preg_match('/^final readonly class Options\b.*?^}$/ms', $source, $options);
eval(implode("\n", $constants[0])."\n".$options[0]);

try {
    $parsed = Options::fromArguments(array_slice($argv, 1));
    echo json_encode($parsed->projectSelectors);
} catch (Throwable $error) {
    echo 'error: '.$error->getMessage();
}
