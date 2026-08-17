<?php

// ============================================================================
// Harness test cilik-cilikan — ora ono dependency, mlaku ing PHP 7.2 CLI.
//
//   php tests/run.php
//
// Saben kegagalan nyebut berkas/route sing salah, dudu mung jumlah total.
// ============================================================================

$test_state = [
    "pass" => 0,
    "fail" => 0,
    "failures" => [],
    "subject" => "-",
    "current" => null,
];

function subject($name)
{
    global $test_state;

    $test_state["subject"] = $name;

    echo "\n\033[1m{$name}\033[0m\n";
}

function it($name, $callback)
{
    global $test_state;

    $test_state["current"] = ["name" => $name, "errors" => []];

    try {
        $callback();
    } catch (Exception $e) {
        $test_state["current"]["errors"][] = get_class($e) . ": " . $e->getMessage();
    } catch (Throwable $e) {
        $test_state["current"]["errors"][] = get_class($e) . ": " . $e->getMessage();
    }

    $errors = $test_state["current"]["errors"];

    if (empty($errors)) {
        $test_state["pass"]++;

        echo "  \033[32mOK\033[0m   {$name}\n";
    } else {
        $test_state["fail"]++;

        echo "  \033[31mFAIL\033[0m {$name}\n";

        foreach ($errors as $error) {
            echo "       - {$error}\n";
        }

        $test_state["failures"][] = [
            "subject" => $test_state["subject"],
            "name" => $name,
            "errors" => $errors,
        ];
    }

    $test_state["current"] = null;
}

function fail($message)
{
    global $test_state;

    if (null === $test_state["current"]) {
        throw new RuntimeException("fail() dipanggil ing njaba it(): {$message}");
    }

    $test_state["current"]["errors"][] = $message;
}

function shorten($value, $length = 300)
{
    if (is_array($value) or is_object($value)) {
        $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    if (is_bool($value)) return $value ? "true" : "false";

    if (null === $value) return "null";

    $value = (string) $value;

    $value = preg_replace('/\s+/', " ", $value);

    if (strlen($value) <= $length) return $value;

    return substr($value, 0, $length) . "...";
}

function assertSame($expected, $actual, $label)
{
    if ($expected === $actual) return;

    fail(sprintf(
        "%s: dikarepke %s (%s), oleh %s (%s)",
        $label,
        shorten($expected),
        gettype($expected),
        shorten($actual),
        gettype($actual)
    ));
}

function assertEquals($expected, $actual, $label)
{
    if ($expected == $actual) return;

    fail(sprintf("%s: dikarepke %s, oleh %s", $label, shorten($expected), shorten($actual)));
}

function assertTrue($value, $label)
{
    if (true === $value) return;

    fail("{$label}: dikarepke true, oleh " . shorten($value));
}

function assertFalse($value, $label)
{
    if (false === $value) return;

    fail("{$label}: dikarepke false, oleh " . shorten($value));
}

function assertNull($value, $label)
{
    if (null === $value) return;

    fail("{$label}: dikarepke null, oleh " . shorten($value));
}

function assertNotNull($value, $label)
{
    if (null !== $value) return;

    fail("{$label}: ora oleh null");
}

function assertContains($needle, $haystack, $label)
{
    if (false !== strpos((string) $haystack, (string) $needle)) return;

    fail("{$label}: kudu ngemot " . shorten($needle) . ", isine " . shorten($haystack));
}

function assertNotContains($needle, $haystack, $label)
{
    if (false === strpos((string) $haystack, (string) $needle)) return;

    fail("{$label}: ora oleh ngemot " . shorten($needle) . ", isine " . shorten($haystack));
}

function assertCount($expected, $value, $label)
{
    $actual = is_array($value) ? count($value) : -1;

    if ($expected === $actual) return;

    fail("{$label}: dikarepke {$expected} baris, oleh {$actual} — " . shorten($value));
}

function testSummary()
{
    global $test_state;

    $total = $test_state["pass"] + $test_state["fail"];

    echo "\n" . str_repeat("-", 72) . "\n";

    if (0 === $test_state["fail"]) {
        echo "\033[32mKabeh lulus\033[0m — {$total} test\n";

        return 0;
    }

    echo "\033[31m{$test_state["fail"]} gagal\033[0m seko {$total} test\n\n";

    echo "Rincian per berkas/route:\n";

    $grouped = [];

    foreach ($test_state["failures"] as $failure) {
        $grouped[$failure["subject"]][] = $failure;
    }

    foreach ($grouped as $subject => $failures) {
        echo "\n  {$subject}\n";

        foreach ($failures as $failure) {
            echo "    - {$failure["name"]}\n";

            foreach ($failure["errors"] as $error) {
                echo "      {$error}\n";
            }
        }
    }

    echo "\n";

    return 1;
}
