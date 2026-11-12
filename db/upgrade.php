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

/**
 * Slideshow module upgrade.
 *
 * @package    mod_slideshow
 * @copyright  2024 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute slideshow upgrade from the given old version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_slideshow_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2023100906) {
        require_once(__DIR__ . '/../lib.php');
        slideshow_upgrade_migrate_slide_content_files();
        upgrade_mod_savepoint(true, 2023100906, 'slideshow');
    }

    if ($oldversion < 2026032811) {
        // Moodle 2 backup/restore API enabled; no schema change.
        upgrade_mod_savepoint(true, 2026032811, 'slideshow');
    }

    if ($oldversion < 2026032813) {
        // The slideshow_slide.slideshow column must reference slideshow.id ($cm->instance), not course_modules.id.
        $slideshowmoduleid = $DB->get_field('modules', 'id', ['name' => 'slideshow'], IGNORE_MISSING);
        if ($slideshowmoduleid) {
            $slides = $DB->get_records('slideshow_slide', [], 'id ASC');
            foreach ($slides as $slide) {
                $cm = $DB->get_record('course_modules', [
                    'id' => $slide->slideshow,
                    'module' => $slideshowmoduleid,
                ], 'instance', IGNORE_MISSING);
                if ($cm) {
                    $DB->set_field('slideshow_slide', 'slideshow', $cm->instance, ['id' => $slide->id]);
                }
            }
        }
        upgrade_mod_savepoint(true, 2026032813, 'slideshow');
    }

    if ($oldversion < 2026032816) {
        upgrade_set_timeout(3600);
        $slides = $DB->get_recordset('slideshow_slide', null, 'id ASC', 'id, content, contentformat');
        foreach ($slides as $slide) {
            $format = (int) ($slide->contentformat ?? FORMAT_HTML);
            $content = (string) $slide->content;
            $clean = $content === '' ? '' : clean_text($content, $format);
            if ($clean !== $content) {
                $DB->set_field('slideshow_slide', 'content', $clean, ['id' => $slide->id]);
            }
        }
        $slides->close();
        upgrade_mod_savepoint(true, 2026032816, 'slideshow');
    }

    if ($oldversion < 2026032817) {
        require_once(__DIR__ . '/../lib.php');
        upgrade_set_timeout(3600);
        slideshow_upgrade_migrate_slide_content_files();
        upgrade_mod_savepoint(true, 2026032817, 'slideshow');
    }

    if ($oldversion < 2026102801) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('slideshow_slide');
        $field = new xmldb_field(
            'layout',
            XMLDB_TYPE_CHAR,
            '20',
            null,
            XMLDB_NOTNULL,
            null,
            'background',
            'contentformat'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026102801, 'slideshow');
    }

    if ($oldversion < 2026102803) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('slideshow_slide');
        $field = new xmldb_field(
            'hidetitle',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'name'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026102803, 'slideshow');
    }

    if ($oldversion < 2026103000) {
        // Slides written by other plugins or restored from older backups may hold uncleaned HTML.
        // Clean every stored body with the same policy as the save paths.
        upgrade_set_timeout(3600);
        $slides = $DB->get_recordset('slideshow_slide', null, 'id ASC', 'id, content, contentformat');
        foreach ($slides as $slide) {
            $content = (string) $slide->content;
            if ($content === '') {
                continue;
            }
            $clean = clean_text($content, (int) ($slide->contentformat ?? FORMAT_HTML));
            if ($clean !== $content) {
                $DB->set_field('slideshow_slide', 'content', $clean, ['id' => $slide->id]);
            }
        }
        $slides->close();

        // Remove featured images whose slide no longer exists.
        $fs = get_file_storage();
        $sql = "SELECT DISTINCT f.contextid, f.itemid
                  FROM {files} f
             LEFT JOIN {slideshow_slide} s ON s.id = f.itemid
                 WHERE f.component = :component
                   AND f.filearea = :filearea
                   AND s.id IS NULL";
        $orphans = $DB->get_recordset_sql($sql, ['component' => 'mod_slideshow', 'filearea' => 'image']);
        foreach ($orphans as $orphan) {
            $fs->delete_area_files((int) $orphan->contextid, 'mod_slideshow', 'image', (int) $orphan->itemid);
        }
        $orphans->close();

        upgrade_mod_savepoint(true, 2026103000, 'slideshow');
    }

    if ($oldversion < 2026111900) {
        // Credit line shown under the featured image, with the hash of the file it credits.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('slideshow_slide');
        $field = new xmldb_field('imagecredit', XMLDB_TYPE_TEXT, null, null, null, null, null, 'timemodified');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('imagecredithash', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'imagecredit');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026111900, 'slideshow');
    }

    if ($oldversion < 2026113000) {
        // Whether the credit of the featured image is shown.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('slideshow_slide');
        $field = new xmldb_field('showimagecredit', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'hidetitle');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026113000, 'slideshow');
    }

    return true;
}
