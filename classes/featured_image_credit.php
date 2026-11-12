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

/**
 * Credit line shown under a slide's featured image.
 *
 * The line is stored on the slide with the content hash of the image file it
 * credits. It is shown only while that file is still the featured image, so
 * replacing the image by any path (slide form, quick edit, image editor,
 * restore of another file) hides a credit that no longer applies.
 *
 * Other plugins compose the line and store it through {@see self::set()}; this
 * plugin only cleans, stores and displays it.
 *
 * An image without a stored credit can show the author and license Moodle keeps
 * with the file instead, see {@see self::from_file_fields()}.
 *
 * @package    mod_slideshow
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class featured_image_credit {
    /** @var int Longest stored credit HTML, in characters. */
    public const MAX_LENGTH = 2000;

    /**
     * Store (or clear with null) the credit line shown under a slide's featured image.
     *
     * HTML is cleaned with clean_text(FORMAT_HTML), max 2000 chars.
     *
     * @param int $slideid slideshow_slide.id.
     * @param string|null $html Credit HTML, or null to clear the credit.
     * @param string|null $contenthash Content hash of the featured image file the credit belongs to.
     * @return void
     */
    public static function set(int $slideid, ?string $html, ?string $contenthash): void {
        global $DB;

        [$credit, $hash] = self::clean_fields($html, $contenthash);
        $DB->update_record('slideshow_slide', (object) [
            'id' => $slideid,
            'imagecredit' => $credit,
            'imagecredithash' => $credit === null ? null : $hash,
        ]);
    }

    /**
     * Credit HTML when it belongs to the given live file, else null.
     *
     * @param \stdClass $slide Slide row with imagecredit and imagecredithash.
     * @param \stored_file|null $featured Featured image file currently stored for the slide.
     * @return string|null Stored (cleaned) credit HTML, still to be passed through format_text().
     */
    public static function for_file(\stdClass $slide, ?\stored_file $featured): ?string {
        $credit = (string) ($slide->imagecredit ?? '');
        $hash = (string) ($slide->imagecredithash ?? '');
        if ($featured === null || $credit === '' || $hash === '' || $featured->get_contenthash() !== $hash) {
            return null;
        }
        return $credit;
    }

    /**
     * Credit line made of the author and license stored with a file.
     *
     * Only public domain and Creative Commons licenses give a credit. Moodle fills the author of any
     * upload with the name of the uploader, so an unspecified or reserved license is not a credit.
     *
     * @param \stored_file $file Featured image file.
     * @return string Escaped HTML, empty when the file has no such license.
     */
    public static function from_file_fields(\stored_file $file): string {
        global $CFG;
        require_once($CFG->libdir . '/licenselib.php');

        $shortname = (string) $file->get_license();
        $license = $shortname === '' ? null : \license_manager::get_license_by_shortname($shortname);
        if (!$license) {
            return '';
        }
        $source = clean_param((string) $license->source, PARAM_URL);
        $isweb = in_array(parse_url($source, PHP_URL_SCHEME), ['http', 'https'], true);
        if ($shortname !== 'public' && !($isweb && self::is_creative_commons($source))) {
            return '';
        }

        $author = trim((string) $file->get_author());
        $name = format_string($license->fullname, true, ['context' => \context_system::instance()]);
        $parts = $author === '' ? [] : [s($author)];
        $parts[] = $isweb ? \html_writer::link($source, $name) : $name;
        return implode(', ', $parts);
    }

    /**
     * Whether a license address is on the Creative Commons site.
     *
     * @param string $url License address.
     * @return bool
     */
    private static function is_creative_commons(string $url): bool {
        $host = \core_text::strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host === 'creativecommons.org' || $host === 'www.creativecommons.org';
    }

    /**
     * Clean a credit and its file hash from any source (API, backup file).
     *
     * @param mixed $html Credit HTML.
     * @param mixed $contenthash File content hash.
     * @return array{0: string|null, 1: string|null} Cleaned credit (null when empty) and hash (null unless 40 hex characters).
     */
    public static function clean_fields($html, $contenthash): array {
        $credit = is_string($html) ? trim(clean_text($html, FORMAT_HTML)) : '';
        if (\core_text::strlen($credit) > self::MAX_LENGTH) {
            // Cut, then clean again so the purifier closes any tag the cut left open.
            $credit = trim(clean_text(\core_text::substr($credit, 0, self::MAX_LENGTH), FORMAT_HTML));
            if (\core_text::strlen($credit) > self::MAX_LENGTH) {
                $credit = '';
            }
        }
        $hash = is_string($contenthash) && preg_match('/^[0-9a-f]{40}$/', $contenthash) === 1 ? $contenthash : null;
        return [$credit === '' ? null : $credit, $hash];
    }
}
