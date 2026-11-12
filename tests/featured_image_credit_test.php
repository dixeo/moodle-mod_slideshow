<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_slideshow;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/slideshow/locallib.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Tests for the credit line under a slide's featured image.
 *
 * @package    mod_slideshow
 * @category   test
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_slideshow\featured_image_credit
 */
final class featured_image_credit_test extends \advanced_testcase {
    /** @var string Credit line as composed by a caller. */
    private const CREDIT = '<span class="dixeo-image-credit">Photo: <a href="https://example.org/leaf">Leaf</a> by Jane, '
        . '<a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> (via Openverse)</span>';

    /**
     * Stored HTML is cleaned.
     */
    public function test_set_cleans_the_html(): void {
        $this->resetAfterTest();
        [, , , $slideid, $file] = $this->create_fixture();

        featured_image_credit::set($slideid, '<span onclick="x()">Photo</span><script>alert(1)</script>', $file->get_contenthash());

        $slide = $this->slide($slideid);
        $this->assertStringContainsString('Photo', $slide->imagecredit);
        $this->assertStringNotContainsString('<script', $slide->imagecredit);
        $this->assertStringNotContainsString('onclick', $slide->imagecredit);
        $this->assertSame($file->get_contenthash(), $slide->imagecredithash);
    }

    /**
     * Null clears the credit and its hash.
     */
    public function test_set_null_clears(): void {
        $this->resetAfterTest();
        [, , , $slideid, $file] = $this->create_fixture();
        featured_image_credit::set($slideid, self::CREDIT, $file->get_contenthash());

        featured_image_credit::set($slideid, null, $file->get_contenthash());

        $slide = $this->slide($slideid);
        $this->assertNull($slide->imagecredit);
        $this->assertNull($slide->imagecredithash);
    }

    /**
     * The credit belongs to one file and disappears when the file changes.
     */
    public function test_for_file_matches_by_hash(): void {
        $this->resetAfterTest();
        [, , $context, $slideid, $file] = $this->create_fixture();
        featured_image_credit::set($slideid, self::CREDIT, $file->get_contenthash());

        $this->assertStringContainsString('Leaf', (string) featured_image_credit::for_file($this->slide($slideid), $file));

        $file->delete();
        $other = $this->store_image($context, $slideid, 'other.png', [200, 30, 30]);
        $this->assertNull(featured_image_credit::for_file($this->slide($slideid), $other));
        $this->assertNull(featured_image_credit::for_file($this->slide($slideid), null));
    }

    /**
     * A malformed hash is never stored.
     */
    public function test_clean_fields_refuses_a_bad_hash(): void {
        $this->resetAfterTest();

        [$credit, $hash] = featured_image_credit::clean_fields(self::CREDIT, 'not-a-hash');

        $this->assertNotNull($credit);
        $this->assertNull($hash);
    }

    /**
     * The player shows the credit under the featured image, with working links.
     */
    public function test_player_renders_the_credit(): void {
        $this->resetAfterTest();
        [, , $context, $slideid, $file] = $this->create_fixture(MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT);
        featured_image_credit::set($slideid, self::CREDIT, $file->get_contenthash());

        $html = slideshow_render_player_slide($this->slide($slideid), $context);

        $this->assertStringContainsString('class="slideshow-image-credit"', $html);
        $this->assertStringContainsString('aria-label="' . get_string('imagecredit', 'slideshow') . '"', $html);
        $this->assertStringContainsString('href="https://creativecommons.org/licenses/by/4.0/"', $html);
    }

    /**
     * The background layout shows the credit as a bar on the slide.
     */
    public function test_background_layout_renders_the_credit(): void {
        $this->resetAfterTest();
        [, , $context, $slideid, $file] = $this->create_fixture(MOD_SLIDESHOW_LAYOUT_BACKGROUND);
        featured_image_credit::set($slideid, self::CREDIT, $file->get_contenthash());

        $html = slideshow_render_player_slide($this->slide($slideid), $context);

        $this->assertStringContainsString('has-image-credit', $html);
        $this->assertStringContainsString('slideshow-image-credit', $html);
    }

    /**
     * A credit for a replaced image is not shown.
     */
    public function test_player_hides_a_stale_credit(): void {
        $this->resetAfterTest();
        [, , $context, $slideid, $file] = $this->create_fixture(MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT);
        featured_image_credit::set($slideid, self::CREDIT, $file->get_contenthash());
        $file->delete();
        $this->store_image($context, $slideid, 'other.png', [200, 30, 30]);

        $html = slideshow_render_player_slide($this->slide($slideid), $context);

        $this->assert_empty_credit_container($html);
    }

    /**
     * Layouts that show the featured image.
     *
     * @return array<string, array{0: string}>
     */
    public static function image_layout_provider(): array {
        return [
            'side' => [MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT],
            'background' => [MOD_SLIDESHOW_LAYOUT_BACKGROUND],
        ];
    }

    /**
     * An image slide with no credit has the credit container, hidden, so it can be filled in place.
     *
     * @dataProvider image_layout_provider
     * @param string $layout Slide layout.
     */
    public function test_image_slide_without_credit_has_a_hidden_container(string $layout): void {
        $this->resetAfterTest();
        [, , $context, $slideid] = $this->create_fixture($layout);

        $html = slideshow_render_player_slide($this->slide($slideid), $context);

        $this->assert_empty_credit_container($html);
        $this->assertStringContainsString('role="note"', $html);
        $this->assertStringContainsString('aria-label="' . get_string('imagecredit', 'slideshow') . '"', $html);
        if ($layout === MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT) {
            $this->assertStringContainsString('class="slide-media-column"', $html);
        }
    }

    /**
     * Licenses with whether they give a credit from the file fields.
     *
     * @return array<string, array{0: string|null, 1: bool}>
     */
    public static function license_provider(): array {
        return [
            'none' => [null, false],
            'unknown' => ['unknown', false],
            'all rights reserved' => ['allrightsreserved', false],
            'not registered' => ['cc-gone', false],
            'public domain' => ['public', true],
            'CC BY' => ['cc-4.0', true],
            'CC BY-NC-SA' => ['cc-nc-sa-4.0', true],
        ];
    }

    /**
     * Only open licenses show the author and license of the file.
     *
     * @dataProvider license_provider
     * @param string|null $license License short name.
     * @param bool $shown Whether the credit is shown.
     */
    public function test_file_fields_credit_by_license(?string $license, bool $shown): void {
        $this->resetAfterTest();
        [, , $context, $slideid, $file] = $this->create_fixture();
        $file->set_author('Jane Doe');
        $file->set_license($license);

        $html = slideshow_render_player_slide($this->slide($slideid), $context);

        if ($shown) {
            $this->assertStringContainsString('has-image-credit', $html);
            $this->assertStringContainsString('Jane Doe, <a href="', $html);
        } else {
            $this->assert_empty_credit_container($html);
        }
    }

    /**
     * A custom license gives a credit only when it is a Creative Commons one, and no unsafe link is made.
     */
    public function test_file_fields_custom_licenses(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/licenselib.php');
        $sources = [
            'cc-3.0' => 'https://creativecommons.org/licenses/by/3.0/',
            'house' => 'https://example.org/license',
            'lookalike' => 'https://creativecommons.org.example.org/by/',
            'script' => 'javascript://creativecommons.org/%0aalert(1)',
        ];
        foreach ($sources as $shortname => $source) {
            \license_manager::save((object) [
                'shortname' => $shortname,
                'fullname' => 'License ' . $shortname,
                'source' => $source,
                'enabled' => 1,
                'version' => 2026010100,
            ]);
        }
        [, , , , $file] = $this->create_fixture();

        $credits = [];
        foreach (array_keys($sources) as $shortname) {
            $file->set_license($shortname);
            $credits[$shortname] = featured_image_credit::from_file_fields($file);
        }

        $this->assertSame(
            ['cc-3.0' => '<a href="https://creativecommons.org/licenses/by/3.0/">License cc-3.0</a>',
                'house' => '', 'lookalike' => '', 'script' => ''],
            $credits
        );
    }

    /**
     * The author is escaped.
     */
    public function test_file_fields_author_is_escaped(): void {
        $this->resetAfterTest();
        [, , , , $file] = $this->create_fixture();
        $file->set_author('<img src=x onerror=alert(1)>');
        $file->set_license('cc-4.0');

        $html = featured_image_credit::from_file_fields($file);

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img', $html);
    }

    /**
     * The slide option hides any credit, with its container, and a stored credit wins over the file fields.
     *
     * @dataProvider image_layout_provider
     * @param string $layout Slide layout.
     */
    public function test_option_hides_any_credit(string $layout): void {
        global $DB;
        $this->resetAfterTest();
        [, , $context, $slideid, $file] = $this->create_fixture($layout);
        $file->set_author('File author');
        $file->set_license('cc-4.0');
        $DB->set_field('slideshow_slide', 'showimagecredit', 0, ['id' => $slideid]);
        $this->assert_no_credit_container(slideshow_render_player_slide($this->slide($slideid), $context));

        featured_image_credit::set($slideid, self::CREDIT, $file->get_contenthash());
        $html = slideshow_render_player_slide($this->slide($slideid), $context);
        $this->assert_no_credit_container($html);
        $this->assertStringNotContainsString('Leaf', $html);

        // Hiding keeps the stored credit, so showing it again brings it back.
        $DB->set_field('slideshow_slide', 'showimagecredit', 1, ['id' => $slideid]);
        $html = slideshow_render_player_slide($this->slide($slideid), $context);
        $this->assertStringContainsString('Leaf', $html);
        $this->assertStringNotContainsString('File author', $html);
    }

    /**
     * Backup and restore keep the option and the file fields.
     */
    public function test_backup_restore_keeps_the_file_fields_and_option(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $slideshow, , $slideid, $file] = $this->create_fixture();
        $file->set_author('Jane Doe');
        $file->set_license('cc-4.0');

        [, $newcontext, $newslide] = $this->backup_and_restore((int) $slideshow->cmid);
        $this->assertStringContainsString('Jane Doe, ', slideshow_render_player_slide($newslide, $newcontext));

        $DB->set_field('slideshow_slide', 'showimagecredit', 0, ['id' => $slideid]);
        [, $newcontext, $newslide] = $this->backup_and_restore((int) $slideshow->cmid);
        $this->assertSame(0, (int) $newslide->showimagecredit);
        $this->assert_no_credit_container(slideshow_render_player_slide($newslide, $newcontext));
    }

    /**
     * The player form saves the option, and a call without it keeps the stored value.
     */
    public function test_save_slide_stores_the_option(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $slideshow, , $slideid] = $this->create_fixture();
        $args = [
            'cmid' => (int) $slideshow->cmid,
            'slideid' => $slideid,
            'name' => 'Leaves',
            'layout' => MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT,
            'hascontent' => true,
            'content' => '<p>Body</p>',
        ];

        external\save_slide::execute(...$args, showimagecredit: false);
        $this->assertSame(0, (int) $this->slide($slideid)->showimagecredit);
        external\save_slide::execute(...$args);
        $this->assertSame(0, (int) $this->slide($slideid)->showimagecredit);
        external\save_slide::execute(...$args, showimagecredit: true);
        $this->assertSame(1, (int) $this->slide($slideid)->showimagecredit);
    }

    /**
     * Backup and restore keep the credit, remap the course link and the credit still shows.
     */
    public function test_backup_restore_keeps_the_credit(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $slideshow, , $slideid, $file] = $this->create_fixture(MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT);
        $credit = self::CREDIT . ' <a href="' . (new \moodle_url('/course/view.php', [
            'id' => $course->id,
            'dixeoimagecredits' => 1,
        ]))->out() . '">Image credits</a>';
        featured_image_credit::set($slideid, $credit, $file->get_contenthash());

        [$newcourse, $newcontext, $newslide] = $this->backup_and_restore((int) $slideshow->cmid);

        $this->assertSame($file->get_contenthash(), $newslide->imagecredithash);
        $this->assertStringContainsString('Leaf', $newslide->imagecredit);
        $link = '/course/view.php?id=' . $newcourse->id . '&amp;dixeoimagecredits=1';
        $this->assertStringContainsString($link, $newslide->imagecredit);
        $html = slideshow_render_player_slide($newslide, $newcontext);
        $this->assertStringContainsString('slideshow-image-credit', $html);
    }

    /**
     * A tampered backup is cleaned on restore and a bad hash is dropped.
     */
    public function test_restore_cleans_a_tampered_credit(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $slideshow, , $slideid] = $this->create_fixture(MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT);
        // Written around the API, like a crafted backup file would carry it.
        $DB->update_record('slideshow_slide', (object) [
            'id' => $slideid,
            'imagecredit' => 'Photo<script>alert(1)</script><img src="x" onerror="alert(2)">',
            'imagecredithash' => 'ZZZ<script>',
        ]);

        [, $newcontext, $newslide] = $this->backup_and_restore((int) $slideshow->cmid);

        $this->assertStringNotContainsString('<script', (string) $newslide->imagecredit);
        $this->assertStringNotContainsString('onerror', (string) $newslide->imagecredit);
        $this->assertNull($newslide->imagecredithash);
        $html = slideshow_render_player_slide($newslide, $newcontext);
        $this->assertStringNotContainsString('<script', $html);
        $this->assert_empty_credit_container($html);
    }

    /**
     * Assert that a slide has its credit container, empty and hidden, and is not marked as credited.
     *
     * @param string $html Slide markup.
     * @return void
     */
    private function assert_empty_credit_container(string $html): void {
        $this->assertMatchesRegularExpression('/<div class="slideshow-image-credit"[^>]*\shidden="hidden"[^>]*><\/div>/', $html);
        $this->assertStringNotContainsString('has-image-credit', $html);
    }

    /**
     * Assert that a slide has no credit container, so nothing can fill it on the page.
     *
     * @param string $html Slide markup.
     * @return void
     */
    private function assert_no_credit_container(string $html): void {
        $this->assertStringNotContainsString('slideshow-image-credit', $html);
        $this->assertStringNotContainsString('has-image-credit', $html);
    }

    /**
     * Duplicating the activity keeps the credit.
     */
    public function test_duplicate_keeps_the_credit(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $slideshow, , $slideid, $file] = $this->create_fixture(MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT);
        featured_image_credit::set($slideid, self::CREDIT, $file->get_contenthash());

        $cm = get_coursemodule_from_id('slideshow', $slideshow->cmid, 0, false, MUST_EXIST);
        $newcm = duplicate_module($course, $cm);

        $newslide = $DB->get_record('slideshow_slide', ['slideshow' => $newcm->instance], '*', MUST_EXIST);
        $this->assertSame($file->get_contenthash(), $newslide->imagecredithash);
        $html = slideshow_render_player_slide($newslide, \context_module::instance($newcm->id));
        $this->assertStringContainsString('slideshow-image-credit', $html);
    }

    /**
     * Course, slideshow, context, slide id and featured image.
     *
     * @param string $layout Slide layout.
     * @return array{0: \stdClass, 1: \stdClass, 2: \context_module, 3: int, 4: \stored_file}
     */
    private function create_fixture(string $layout = MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT): array {
        $course = $this->getDataGenerator()->create_course();
        $slideshow = $this->getDataGenerator()->create_module('slideshow', ['course' => $course->id]);
        $context = \context_module::instance($slideshow->cmid);
        $slideid = (int) $this->getDataGenerator()->get_plugin_generator('mod_slideshow')->create_slide([
            'slideshow' => $slideshow->id,
            'name' => 'Leaves',
            'content' => '<p>Body</p>',
            'layout' => $layout,
        ]);
        $file = $this->store_image($context, $slideid, 'leaf.png', [30, 120, 40]);
        return [$course, $slideshow, $context, $slideid, $file];
    }

    /**
     * Store a small PNG as the slide's featured image.
     *
     * @param \context $context Module context.
     * @param int $slideid Slide id.
     * @param string $filename File name.
     * @param int[] $rgb Fill colour.
     * @return \stored_file
     */
    private function store_image(\context $context, int $slideid, string $filename, array $rgb): \stored_file {
        $image = imagecreatetruecolor(4, 4);
        imagefill($image, 0, 0, imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        return get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_slideshow',
            'filearea' => 'image',
            'itemid' => $slideid,
            'filepath' => '/',
            'filename' => $filename,
        ], $bytes);
    }

    /**
     * Slide row.
     *
     * @param int $slideid Slide id.
     * @return \stdClass
     */
    private function slide(int $slideid): \stdClass {
        global $DB;
        return $DB->get_record('slideshow_slide', ['id' => $slideid], '*', MUST_EXIST);
    }

    /**
     * Back up the activity and restore it into a new course.
     *
     * @param int $cmid Course module id.
     * @return array{0: \stdClass, 1: \context_module, 2: \stdClass} New course, module context and slide row.
     */
    private function backup_and_restore(int $cmid): array {
        global $DB, $USER;

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourse = $this->getDataGenerator()->create_course();
        $rc = new \restore_controller(
            $backupid,
            $newcourse->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_record('slideshow', ['course' => $newcourse->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('slideshow', $restored->id, $newcourse->id, false, MUST_EXIST);
        $slide = $DB->get_record('slideshow_slide', ['slideshow' => $restored->id], '*', MUST_EXIST);
        return [$newcourse, \context_module::instance($cm->id), $slide];
    }
}
