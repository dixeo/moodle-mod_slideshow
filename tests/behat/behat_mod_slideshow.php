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

/**
 * Behat steps for mod_slideshow.
 *
 * @package    mod_slideshow
 * @category   test
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat steps for mod_slideshow.
 */
class behat_mod_slideshow extends behat_base {
    /**
     * Add a slide with a featured image and a credit line to a slideshow.
     *
     * @Given the slideshow :idnumber has a slide :name with a featured image credited :credit
     * @param string $idnumber Slideshow course module idnumber.
     * @param string $name Slide title.
     * @param string $credit Credit line HTML.
     */
    public function the_slideshow_has_a_slide_with_a_credited_featured_image(string $idnumber, string $name, string $credit): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/slideshow/locallib.php');

        $cm = $DB->get_record('course_modules', ['idnumber' => $idnumber], '*', MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $slideid = (int) $DB->insert_record('slideshow_slide', (object) [
            'slideshow' => $cm->instance,
            'name' => $name,
            'hidetitle' => 0,
            'content' => '<p>' . s($name) . '</p>',
            'contentformat' => FORMAT_HTML,
            'layout' => MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT,
            'hidden' => 0,
            'sortorder' => 0,
            'timemodified' => time(),
        ]);

        $image = imagecreatetruecolor(8, 8);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 40));
        ob_start();
        imagepng($image);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_slideshow',
            'filearea' => 'image',
            'itemid' => $slideid,
            'filepath' => '/',
            'filename' => 'featured.png',
        ], ob_get_clean());

        \mod_slideshow\featured_image_credit::set($slideid, $credit, $file->get_contenthash());
    }
}
