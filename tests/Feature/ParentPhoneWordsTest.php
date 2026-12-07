<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The phone app cannot read the website's translation files, so it carries its own list (mobile/src/words.ts). Two ways it could
 * drift: a screen says a line the list does not have (it would stay English), or a line both say reads differently on each.
 */
class ParentPhoneWordsTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    private function phoneWords(): array
    {
        preg_match_all('/^  ("(?:\\\\.|[^"\\\\])*"): \[("(?:\\\\.|[^"\\\\])*"), ("(?:\\\\.|[^"\\\\])*")\],\r?$/m', (string) file_get_contents(base_path('mobile/src/words.ts')), $rows, PREG_SET_ORDER);

        $words = [];
        foreach ($rows as $row) {
            $words[json_decode($row[1])] = [json_decode($row[2]), json_decode($row[3])];
        }

        return $words;
    }

    /** The text of a call's first argument, starting just after its opening bracket. */
    private function firstArgument(string $code, int $from): string
    {
        $depth = 0;
        $quote = null;
        for ($i = $from, $end = strlen($code); $i < $end; $i++) {
            $c = $code[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === $quote) {
                    $quote = null;
                }
            } elseif ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
            } elseif (str_contains('([{', $c)) {
                $depth++;
            } elseif (str_contains(')]}', $c)) {
                if ($depth === 0) {
                    break;
                }
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                break;
            }
        }

        return substr($code, $from, $i - $from);
    }

    public function test_every_line_a_phone_screen_translates_is_in_the_list(): void
    {
        $words = $this->phoneWords();
        $this->assertGreaterThan(300, count($words), 'the phone word list was not read');

        $missing = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('mobile/src'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! preg_match('/\.tsx?$/', $file->getFilename()) || in_array($file->getFilename(), ['words.ts', 'lang.tsx'], true)) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            preg_match_all('/(?<![\w.$])t\(/', $code, $calls, PREG_OFFSET_CAPTURE);
            foreach ($calls[0] as [$call, $at]) {
                preg_match_all('/(===|!==)?\s*(\'(?:\\\\.|[^\'\\\\\n])*\'|"(?:\\\\.|[^"\\\\\n])*")/', $this->firstArgument($code, $at + strlen($call)), $literals, PREG_SET_ORDER);
                foreach ($literals as $literal) {
                    $line = stripslashes(substr($literal[2], 1, -1));
                    // A value being compared (=== 'card') is not something said.
                    if ($literal[1] === '' && $line !== '' && ! isset($words[$line])) {
                        $missing[] = $file->getFilename().': '.$line;
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'mobile/src/words.ts lacks these');
    }

    public function test_a_line_the_website_also_says_reads_the_same_on_the_phone(): void
    {
        $fil = json_decode((string) file_get_contents(base_path('lang/fil.json')), true, 512, JSON_THROW_ON_ERROR);
        $ceb = json_decode((string) file_get_contents(base_path('lang/ceb.json')), true, 512, JSON_THROW_ON_ERROR);

        foreach ($this->phoneWords() as $english => [$onPhoneFil, $onPhoneCeb]) {
            if (isset($fil[$english])) {
                $this->assertSame($fil[$english], $onPhoneFil, "Filipino differs for: {$english}");
                $this->assertSame($ceb[$english], $onPhoneCeb, "Cebuano differs for: {$english}");
            }
        }
    }
}
