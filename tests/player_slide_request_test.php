<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_slideshow;

/**
 * Which slide the player opens, and the controls that point at it.
 *
 * @package    mod_slideshow
 * @category   test
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class player_slide_request_test extends \advanced_testcase {
    /**
     * Set up each test case.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Visible slides and the requested id, with the id the player should open.
     *
     * @return array
     */
    public static function requested_slide_provider(): array {
        $slides = [
            30 => (object) ['id' => 30],
            10 => (object) ['id' => 10],
            20 => (object) ['id' => 20],
        ];
        return [
            'empty list' => [[], 10, 0],
            'no request opens the first slide in display order' => [$slides, 0, 30],
            'known id opens that slide' => [$slides, 10, 10],
            'unknown id opens the first slide' => [$slides, 99, 30],
            'negative id opens the first slide' => [$slides, -1, 30],
        ];
    }

    /**
     * An unknown slide id opens the first visible slide in display order.
     *
     * @param array $slides Visible slides.
     * @param int $requestedid Requested slideshow_slide id.
     * @param int $expected Slide id the player opens.
     * @dataProvider requested_slide_provider
     * @covers ::slideshow_player_requested_slide_id
     */
    public function test_requested_slide_opens_that_slide(array $slides, int $requestedid, int $expected): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/slideshow/locallib.php');

        $this->assertSame($expected, slideshow_player_requested_slide_id($slides, $requestedid));
    }

    /**
     * A visible row links to that slide. A hidden row hides that link.
     *
     * @coversNothing
     */
    public function test_slide_list_links_to_the_requested_slide(): void {
        global $OUTPUT;

        $html = $OUTPUT->render_from_template('mod_slideshow/slideshow', [
            'cmid' => 4,
            'canmanage' => true,
            'canview' => true,
            'showactions' => true,
            'slides' => [
                [
                    'id' => 9,
                    'name' => 'Intro',
                    'sortorder' => 1,
                    'index' => 1,
                    'hidden' => false,
                    'preview' => '',
                    'viewurl' => 'https://example.com/mod/slideshow/view.php?id=4&slide=9',
                ],
                [
                    'id' => 11,
                    'name' => 'Hidden',
                    'sortorder' => 2,
                    'index' => 2,
                    'hidden' => true,
                    'preview' => '',
                    'viewurl' => 'https://example.com/mod/slideshow/view.php?id=4&slide=11',
                ],
            ],
        ]);

        $visible = 'href="https://example.com/mod/slideshow/view.php?id=4&amp;slide=9" ' .
            'class="viewslide btn btn-default"';
        $hidden = 'href="https://example.com/mod/slideshow/view.php?id=4&amp;slide=11" ' .
            'class="viewslide btn btn-default hidden"';
        $this->assertStringContainsString($visible, $html);
        $this->assertStringContainsString($hidden, $html);
        $this->assertStringContainsString('fa-pen-to-square', $html);
    }

    /**
     * The player opens on the requested position and uses the list edit icon.
     *
     * @coversNothing
     */
    public function test_player_marks_the_open_slide_and_uses_the_edit_icon(): void {
        global $OUTPUT;

        $html = $OUTPUT->render_from_template('mod_slideshow/player', [
            'cmid' => 1,
            'hasslides' => true,
            'slides' => [['html' => '<div class="slide" data-slideid="20"></div>']],
            'slidecount' => 4,
            'currentposition' => 2,
            'onfirst' => false,
            'onlast' => false,
            'watermarkurl' => 'https://example.com/w.png',
            'caneditslides' => true,
            'showqr' => false,
            'addslideurl' => 'https://example.com/edit',
            'previcon' => '',
            'nexticon' => '',
            'fullscreenicon' => '',
        ]);

        $this->assertStringContainsString('class="currentslide">2/4<', $html);
        $this->assertStringContainsString('class="prev"', $html);
        $this->assertStringContainsString('class="next"', $html);
        $this->assertDoesNotMatchRegularExpression('/class="prev disabled"/', $html);
        $this->assertDoesNotMatchRegularExpression('/class="next disabled"/', $html);
        $this->assertStringContainsString('slideshow-edit-cog', $html);
        $this->assertStringContainsString('fa-pen-to-square', $html);
        $this->assertStringNotContainsString('fa-gear', $html);
    }
}
