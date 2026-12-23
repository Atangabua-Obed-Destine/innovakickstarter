<?php

namespace Tests\Unit;

use App\Support\LessonSteps;
use Tests\TestCase;

class LessonStepsIndentTest extends TestCase
{
    public function test_code_inside_a_step_keeps_its_own_indentation(): void
    {
        foreach ([2, 3, 4] as $n) {
            $pad = str_repeat(' ', $n);
            $md = "### Steps\n1. **Write it.**\n{$pad}```yaml\n{$pad}services:\n{$pad}  web:\n{$pad}    image: nginx\n{$pad}```\n2. Next.\n";
            $html = (string) LessonSteps::parse($md)[0]['items'][0]['html'];

            $this->assertStringContainsString("services:\n  web:\n    image: nginx", html_entity_decode(strip_tags($html)), "indent of {$n}");
        }
    }

    public function test_a_list_inside_a_list_stays_nested(): void
    {
        $md = "### Steps\n1. **The form.**\n   - Add fields:\n     - Name\n     - Phone\n2. Next.\n";
        $html = (string) LessonSteps::parse($md)[0]['items'][0]['html'];

        $this->assertSame(2, substr_count($html, '<ul>'));
    }
}
