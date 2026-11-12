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
 * Private slideshow module utility functions
 *
 * @package mod_slideshow
 * @copyright  2024 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

global $CFG;

require_once("$CFG->libdir/filelib.php");
require_once("$CFG->libdir/resourcelib.php");
require_once("$CFG->dirroot/mod/slideshow/lib.php");


/**
 * File browsing support class for slide embedded files.
 */
class slideshow_content_file_info extends file_info_stored {
    /**
     * Parent folder in the file browser tree.
     *
     * @return file_info|null
     */
    public function get_parent() {
        if ($this->lf->get_filepath() === '/' && $this->lf->get_filename() === '.') {
            return $this->browser->get_file_info($this->context);
        }
        return parent::get_parent();
    }

    /**
     * Visible label for this file or folder.
     *
     * @return string
     */
    public function get_visible_name() {
        if ($this->lf->get_filepath() === '/' && $this->lf->get_filename() === '.') {
            return $this->topvisiblename;
        }
        return parent::get_visible_name();
    }
}

/**
 * Atto editor options for slide HTML content.
 *
 * @param \context $context Module context.
 * @return array
 */
function slideshow_get_editor_options($context) {
    global $CFG;
    return [
        'subdirs' => 1,
        'maxbytes' => $CFG->maxbytes,
        'maxfiles' => -1,
        'changeformat' => 1,
        'context' => $context,
    ];
}

/**
 * File manager options for the single slide image.
 *
 * @return array
 */
function slideshow_get_image_file_options(): array {
    global $CFG;
    return [
        'subdirs' => 0,
        'maxbytes' => $CFG->maxbytes,
        'maxfiles' => 1,
        'accepted_types' => ['web_image'],
    ];
}

/**
 * Whether submitted slide HTML counts as content.
 *
 * Plain text counts, and so does a body that only embeds media. Empty markup does not.
 *
 * @param array $data Submitted form values. content_editor may be a string or an editor array.
 * @return bool
 */
function slideshow_slide_content_is_present(array $data): bool {
    $editor = $data['content_editor'] ?? '';
    $raw = is_array($editor) ? (string) ($editor['text'] ?? '') : (string) $editor;
    $raw = trim($raw);
    if ($raw === '') {
        return false;
    }
    if (trim(strip_tags($raw)) !== '') {
        return true;
    }
    return (bool) preg_match('/<(img|video|audio|iframe|object|embed)\b/i', $raw);
}

/**
 * Server-side checks for the slide edit form.
 *
 * Content is required for every layout except title only. Unknown layouts are rejected.
 *
 * @param array $data Submitted form values.
 * @return array Field name => error message. Empty when the submission is valid.
 */
function slideshow_validate_slide_submission(array $data): array {
    $errors = [];
    $layout = $data['layout'] ?? '';
    if (!is_string($layout) || !isset(slideshow_get_layouts()[$layout])) {
        $errors['layoutgroup'] = get_string('layoutinvalid', 'slideshow');
    }
    if ($layout !== MOD_SLIDESHOW_LAYOUT_TITLEONLY && !slideshow_slide_content_is_present($data)) {
        $errors['content_editor'] = get_string('contentrequired', 'slideshow');
    }
    return $errors;
}

/**
 * Whether an existing slide opens in the Dixeo editor.
 *
 * local_dixeo_editor depends on local_dixeo. A missing editor plugin, a missing
 * settings class, or Dixeo off for this module keeps the Moodle slide form.
 *
 * @param context $context Module context.
 * @return bool
 */
function slideshow_use_dixeo_editor(context $context): bool {
    if (!\core_plugin_manager::instance()->get_plugin_info('local_dixeo_editor')) {
        return false;
    }
    if (!class_exists(\local_dixeo\external\service_factory::class)) {
        return false;
    }
    return \local_dixeo\external\service_factory::get_settings_config()->enabled_for($context);
}

/**
 * Whether the player modal edits slide HTML with the Moodle editor.
 *
 * The Dixeo editor replaces that field when it is installed, enabled for this
 * module, TinyMCE (which it needs) is enabled, and the user is allowed to use it.
 *
 * @param context $context Module context.
 * @return bool
 */
function slideshow_quick_edit_uses_moodle_editor(context $context): bool {
    if (!slideshow_use_dixeo_editor($context)) {
        return true;
    }
    if (!class_exists(\local_dixeo_editor\local\editor_capability::class)) {
        return true;
    }
    $tinyeditor = \local_dixeo_editor\local\tiny_editor::class;
    if (class_exists($tinyeditor) && !$tinyeditor::is_available()) {
        return true;
    }
    return !\local_dixeo_editor\local\editor_capability::can_edit_module($context);
}

/**
 * Take the required-field note out of a rendered form.
 *
 * The player modal appends the Dixeo editor after the form. The note is then
 * placed after that editor, which is where it sits when the Moodle editor is
 * the last field inside the form.
 *
 * @param string $html Rendered form markup.
 * @return string The note markup, or an empty string when the form has none.
 */
function slideshow_extract_required_note(string &$html): string {
    $note = '';
    $pattern = '#<div class="fdescription required" aria-hidden="true">.*?</div>#s';
    if (preg_match($pattern, $html, $matches)) {
        $note = $matches[0];
        $html = str_replace($matches[0], '', $html);
    }
    return $note;
}

/**
 * Sanitize slide HTML for storage (defense in depth; same policy as display cleaning).
 *
 * @param string $content Raw slide HTML.
 * @param int $format Moodle content format.
 * @return string Cleaned HTML safe for storage.
 */
function slideshow_sanitize_slide_content(string $content, int $format = FORMAT_HTML): string {
    if ($content === '') {
        return '';
    }

    return clean_text($content, $format);
}

/**
 * Whether the current user may load embedded files for a slide via pluginfile.
 *
 * @param stdClass|null $slide slideshow_slide row with a hidden field, or null for legacy shared itemid 0.
 * @param \context $context Module context.
 * @return bool
 */
function slideshow_user_can_view_slide_files(?stdClass $slide, \context $context): bool {
    if ($slide === null) {
        return has_capability('mod/slideshow:manageslides', $context);
    }
    if (empty($slide->hidden)) {
        return true;
    }
    return has_capability('mod/slideshow:viewslides', $context);
}

/**
 * Build a slideshow_slide row for insert or update from validated form fields.
 *
 * Only whitelisted columns are copied; the owning slideshow id is always taken from the course module.
 *
 * @param stdClass $fromform Form data with name, layout, hidetitle, optional showimagecredit, and id when
 *     updating. Any hidden value is ignored.
 * @param int $slideshowid Owning slideshow instance id ($cm->instance).
 * @param bool $isnewslide True when creating a new slide.
 * @param int $sortorder Sort order for new slides only.
 * @return stdClass Record ready for $DB->insert_record or $DB->update_record.
 */
function slideshow_prepare_slide_save_record(
    stdClass $fromform,
    int $slideshowid,
    bool $isnewslide,
    int $sortorder = 0
): stdClass {
    $record = new stdClass();
    $record->name = $fromform->name;
    $record->layout = slideshow_normalize_layout($fromform->layout ?? null);
    // Title only always shows the title, so it does not keep a hide flag.
    if ($record->layout === MOD_SLIDESHOW_LAYOUT_TITLEONLY) {
        $record->hidetitle = 0;
    } else {
        $record->hidetitle = empty($fromform->hidetitle) ? 0 : 1;
    }
    // Title only does not show the field, and a caller may not send it. Both keep the stored value.
    if ($record->layout !== MOD_SLIDESHOW_LAYOUT_TITLEONLY && isset($fromform->showimagecredit)) {
        $record->showimagecredit = empty($fromform->showimagecredit) ? 0 : 1;
    }
    // Visibility is never taken from the submitted form. It is only changed through the
    // set_slide_visibility service, which requires mod/slideshow:manageslides. New slides start
    // visible; updates leave the stored value untouched because the column is not in the record.
    $record->slideshow = $slideshowid;
    $record->timemodified = time();

    if ($isnewslide) {
        $record->hidden = 0;
        $record->sortorder = $sortorder;
        $record->content = '';
        $record->contentformat = FORMAT_HTML;
    } else {
        $record->id = (int) $fromform->id;
    }

    return $record;
}

/**
 * Build a new slideshow_slide row from untrusted input (generation, backup restore, add_instance).
 *
 * Only whitelisted columns are copied. The name is cleaned as PARAM_TEXT, the content with
 * slideshow_sanitize_slide_content(), the content format is limited to format_text_menu() (default
 * FORMAT_HTML) and the layout goes through slideshow_normalize_layout(). Title only always shows the
 * title, so its hide flag is forced to 0.
 *
 * @param int $slideshowid Owning instance id.
 * @param array $slidedata name, content, contentformat, layout, hidetitle, showimagecredit (default 1), hidden.
 * @param int $sortorder Position.
 * @return stdClass Row ready for insert_record().
 */
function slideshow_build_new_slide_record(int $slideshowid, array $slidedata, int $sortorder): stdClass {
    $format = clean_param($slidedata['contentformat'] ?? FORMAT_HTML, PARAM_INT);
    if (!array_key_exists($format, format_text_menu())) {
        $format = (int) FORMAT_HTML;
    }
    $layout = slideshow_normalize_layout(isset($slidedata['layout']) ? (string) $slidedata['layout'] : null);

    return (object) [
        'slideshow' => $slideshowid,
        'name' => clean_param((string) ($slidedata['name'] ?? ''), PARAM_TEXT),
        'hidetitle' => ($layout === MOD_SLIDESHOW_LAYOUT_TITLEONLY || empty($slidedata['hidetitle'])) ? 0 : 1,
        'showimagecredit' => empty($slidedata['showimagecredit'] ?? 1) ? 0 : 1,
        'content' => slideshow_sanitize_slide_content((string) ($slidedata['content'] ?? ''), $format),
        'contentformat' => $format,
        'layout' => $layout,
        'hidden' => empty($slidedata['hidden']) ? 0 : 1,
        'sortorder' => $sortorder,
        'timemodified' => time(),
    ];
}

/** @var string Slide shows a centered title and no body or image. */
define('MOD_SLIDESHOW_LAYOUT_TITLEONLY', 'titleonly');

/** @var string Slide image fills the background, with the title and body on top. No image keeps the light slide. */
define('MOD_SLIDESHOW_LAYOUT_BACKGROUND', 'background');

/** @var string Title on top, image on the left, text on the right. */
define('MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT', 'contentright');

/** @var string Title on top, text on the left, image on the right. */
define('MOD_SLIDESHOW_LAYOUT_CONTENTLEFT', 'contentleft');

/** @var string Title on top, text above the image. */
define('MOD_SLIDESHOW_LAYOUT_CONTENTTOP', 'contenttop');

/** @var string Title on top, text below the image. */
define('MOD_SLIDESHOW_LAYOUT_CONTENTBOTTOM', 'contentbottom');

/** @var int Default max length for slide titles on the slides management list. */
define('MOD_SLIDESHOW_SLIDE_LIST_LABEL_MAX', 80);

/**
 * Layout values the edit form and the player accept.
 *
 * @return array<string, string> Layout value => language string key in mod_slideshow.
 */
function slideshow_get_layouts(): array {
    return [
        MOD_SLIDESHOW_LAYOUT_TITLEONLY => 'layout_titleonly',
        MOD_SLIDESHOW_LAYOUT_BACKGROUND => 'layout_background',
        MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT => 'layout_contentright',
        MOD_SLIDESHOW_LAYOUT_CONTENTLEFT => 'layout_contentleft',
        MOD_SLIDESHOW_LAYOUT_CONTENTTOP => 'layout_contenttop',
        MOD_SLIDESHOW_LAYOUT_CONTENTBOTTOM => 'layout_contentbottom',
    ];
}

/**
 * Whether the layout places the image beside or above the text.
 *
 * @param string $layout Normalized layout.
 * @return bool
 */
function slideshow_layout_is_split(string $layout): bool {
    return $layout === MOD_SLIDESHOW_LAYOUT_CONTENTLEFT
        || $layout === MOD_SLIDESHOW_LAYOUT_CONTENTRIGHT
        || $layout === MOD_SLIDESHOW_LAYOUT_CONTENTTOP
        || $layout === MOD_SLIDESHOW_LAYOUT_CONTENTBOTTOM;
}

/**
 * Whether the layout paints the slide image.
 *
 * Title only never does. The other layouts do when a file is stored.
 *
 * @param string $layout Normalized layout.
 * @return bool
 */
function slideshow_layout_shows_image(string $layout): bool {
    return $layout === MOD_SLIDESHOW_LAYOUT_BACKGROUND || slideshow_layout_is_split($layout);
}

/**
 * Whether the slide shows the credit of its featured image.
 *
 * @param stdClass $slide Slide row with optional showimagecredit. Shown when it is not set.
 * @return bool
 */
function slideshow_slide_shows_image_credit(stdClass $slide): bool {
    return !empty($slide->showimagecredit ?? 1);
}

/**
 * Whether the player shows this slide's title.
 *
 * The title is required on every slide. Title only always shows it. Every
 * other layout hides it when the slide is marked to.
 *
 * @param stdClass $slide Slide row with layout and optional hidetitle.
 * @return bool
 */
function slideshow_slide_shows_title(stdClass $slide): bool {
    $layout = slideshow_normalize_layout($slide->layout ?? null);
    if ($layout === MOD_SLIDESHOW_LAYOUT_TITLEONLY) {
        return true;
    }
    return empty($slide->hidetitle);
}

/**
 * Return a known layout, or background when the value is missing or unknown.
 *
 * An empty image on that background keeps the title and body on the light slide,
 * which is how slides created before layouts, and slides created without one, are shown.
 *
 * @param string|null $layout Stored or submitted layout.
 * @return string One of the MOD_SLIDESHOW_LAYOUT_* values.
 */
function slideshow_normalize_layout(?string $layout): string {
    $layouts = slideshow_get_layouts();
    $layout = (string) $layout;
    if (isset($layouts[$layout])) {
        return $layout;
    }
    return MOD_SLIDESHOW_LAYOUT_BACKGROUND;
}

/**
 * Pluginfile URL for the slide image, when one file is stored.
 *
 * @param \context $context Module context.
 * @param int $slideid Slide id, used as the file itemid.
 * @param bool $thumbnail True to request Moodle's cached thumb preview instead of the original file.
 * @return string|null URL, or null when the slide has no image.
 */
function slideshow_get_slide_image_url(\context $context, int $slideid, bool $thumbnail = false): ?string {
    $file = slideshow_get_slide_image_file($context, $slideid);
    if ($file === null) {
        return null;
    }
    $url = moodle_url::make_pluginfile_url(
        $context->id,
        'mod_slideshow',
        'image',
        $slideid,
        $file->get_filepath(),
        $file->get_filename()
    );
    if ($thumbnail) {
        return $url->out(false, ['preview' => 'thumb']);
    }
    return $url->out(false);
}

/**
 * Stored featured image for a slide, when one file exists.
 *
 * @param \context $context Module context.
 * @param int $slideid Slide id, used as the file itemid.
 * @return \stored_file|null
 */
function slideshow_get_slide_image_file(\context $context, int $slideid): ?\stored_file {
    $fs = get_file_storage();
    $files = $fs->get_area_files(
        $context->id,
        'mod_slideshow',
        'image',
        $slideid,
        'filename',
        false
    );
    foreach ($files as $file) {
        if ($file->is_directory()) {
            continue;
        }
        return $file;
    }
    return null;
}

/**
 * Whether the current user may edit this module's featured images.
 *
 * The control is shown only when the image-editor filter is installed and active,
 * Dixeo is on for the course, and the user has the filter edit capability. The
 * editor webservice rejects anyone else.
 *
 * @param \context $context Module context.
 * @return bool
 */
function slideshow_featured_image_editor_allowed(\context $context): bool {
    if (!class_exists(\filter_dixeo_imageeditor\adapter\feature_gate::class)) {
        return false;
    }
    if (!\filter_dixeo_imageeditor\adapter\feature_gate::is_globally_enabled()) {
        return false;
    }
    if (!class_exists(\local_dixeo\external\service_factory::class)) {
        return false;
    }
    $coursecontext = $context->get_course_context(false);
    if (!$coursecontext instanceof \context) {
        return false;
    }
    if (!\local_dixeo\external\service_factory::get_settings_config()->enabled_for($coursecontext)) {
        return false;
    }
    return has_capability('filter/dixeo_imageeditor:edit', $coursecontext);
}

/**
 * Whether a content-image job is still running for this featured file.
 *
 * @param \stored_file $file Stored featured image.
 * @return bool
 */
function slideshow_featured_image_job_pending(\stored_file $file): bool {
    if (!class_exists(\local_dixeo\service\image\content\location::class)) {
        return false;
    }
    if (!class_exists(\local_dixeo\repository\image\job_repository::class)) {
        return false;
    }
    $location = \local_dixeo\service\image\content\location::from_stored_file($file);
    $pending = \local_dixeo\repository\image\job_repository::get_pending_locationhashes([$location->hash()]);
    return $pending !== [];
}

/**
 * Image-editor control for a featured slide file.
 *
 * The button sits on the slide, outside the backdrop, and uses the same attributes
 * the text filter writes onto an img. An empty string means editing is closed.
 * A pending job sets data-dixeo-pending so the existing poller watches this file.
 *
 * @param \context $context Module context.
 * @param \stored_file $file Stored featured image.
 * @return string
 */
function slideshow_render_featured_image_editor(\context $context, \stored_file $file): string {
    if (!slideshow_featured_image_editor_allowed($context)) {
        return '';
    }
    $coursecontext = $context->get_course_context(false);
    $courseid = $coursecontext instanceof \context ? (int) $coursecontext->instanceid : 0;
    $label = get_string('editimage', 'filter_dixeo_imageeditor');
    $button = html_writer::tag('button', $label, [
        'type' => 'button',
        'class' => 'dixeo-imageeditor-editbtn',
        'data-action' => 'open-editor',
        'aria-label' => $label,
    ]);
    $attrs = [
        'data-dixeo-imageeditor' => '1',
        'data-slideshow-slide' => '1',
        'data-contextid' => $file->get_contextid(),
        'data-component' => $file->get_component(),
        'data-filearea' => $file->get_filearea(),
        'data-itemid' => $file->get_itemid(),
        'data-filepath' => $file->get_filepath(),
        'data-filename' => $file->get_filename(),
        'data-courseid' => $courseid,
        'data-contenthash' => $file->get_contenthash(),
    ];
    if (slideshow_featured_image_job_pending($file)) {
        $attrs['data-dixeo-pending'] = '1';
    }
    return html_writer::div($button, 'dixeo-imageeditor-wrap dixeo-slideshow-imageeditor', $attrs);
}

/**
 * Player markup for one slide.
 *
 * The title is plain text, and it is omitted when the slide hides it. Title only
 * always includes the title and omits the body and the image. A background
 * image is a CSS background on an inner element so the player can set the slide
 * height without removing it. With no image the slide stays on the light background.
 *
 * @param stdClass $slide Slide row with name and layout.
 * @param string $contenthtml Already formatted slide body.
 * @param string|null $imageurl Slide image URL, or null when no file is stored.
 * @param bool $hidden True when the slide is not the one shown first.
 * @param string $editorhtml Image-editor control. A background slide keeps it on the slide; a split layout places it on the image.
 * @param \context|null $context Module context used to format the title (filters, multilang).
 * @param string $credithtml Formatted credit line for the featured image, shown under it; empty for none.
 *     A slide that shows an image has the credit container, hidden while it is empty, so the image
 *     editor can fill it without rebuilding the layout. A slide that hides its credit has none.
 * @return string
 */
function slideshow_render_slide_html(
    stdClass $slide,
    string $contenthtml,
    ?string $imageurl,
    bool $hidden = false,
    string $editorhtml = '',
    ?\context $context = null,
    string $credithtml = ''
): string {
    $layout = slideshow_normalize_layout($slide->layout ?? null);
    $hasimage = slideshow_layout_shows_image($layout) && $imageurl !== null && $imageurl !== '';

    $classes = 'slide no-overflow layout-' . $layout;
    if ($layout === MOD_SLIDESHOW_LAYOUT_BACKGROUND && $hasimage) {
        $classes .= ' has-image';
    }
    $credit = '';
    if ($hasimage && slideshow_slide_shows_image_credit($slide)) {
        $creditattrs = [
            'aria-label' => get_string('imagecredit', 'slideshow'),
            'role' => 'note',
        ];
        if ($credithtml === '') {
            $creditattrs['hidden'] = 'hidden';
        } else {
            $classes .= ' has-image-credit';
        }
        $credit = html_writer::div($credithtml, 'slideshow-image-credit', $creditattrs);
    }
    if ($hidden) {
        $classes .= ' hidden';
    }

    $inner = '';
    if (slideshow_slide_shows_title($slide)) {
        $titleoptions = $context ? ['context' => $context] : [];
        $inner = html_writer::tag('h2', format_string($slide->name ?? '', true, $titleoptions), ['class' => 'slide-title']);
    }

    if ($layout !== MOD_SLIDESHOW_LAYOUT_TITLEONLY) {
        $body = html_writer::div($contenthtml, 'slide-body');
        if (slideshow_layout_is_split($layout)) {
            // The editor sits on the image. The media box stays exposed to assistive
            // technology when that button is inside it.
            $editorinmedia = $editorhtml !== '';
            $mediaattrs = [];
            if ($hasimage) {
                $mediaattrs['style'] = 'background-image:url("' . $imageurl . '")';
            }
            if (!$editorinmedia) {
                $mediaattrs['aria-hidden'] = 'true';
            }
            $media = html_writer::div($editorinmedia ? $editorhtml : '', 'slide-media', $mediaattrs);
            // The credit sits under the image, in the same column.
            $media = html_writer::div($media . $credit, 'slide-media-column');
            $inner .= html_writer::div($media . $body, 'slide-split');
            if ($editorinmedia) {
                $editorhtml = '';
            }
        } else {
            $inner .= $body;
        }
    }

    if ($layout === MOD_SLIDESHOW_LAYOUT_BACKGROUND && $hasimage) {
        $backdrop = html_writer::div('', 'slide-backdrop', [
            'style' => 'background-image:url("' . $imageurl . '")',
            'aria-hidden' => 'true',
        ]);
        // On a background image the credit is a bar along the bottom edge of the slide.
        $inner = $backdrop . html_writer::div($inner, 'slide-layout') . $credit;
    } else {
        $inner = html_writer::div($inner, 'slide-layout');
    }

    return html_writer::div($inner . $editorhtml, $classes, [
        'data-slideid' => (int) ($slide->id ?? 0),
        'data-layout' => $layout,
    ]);
}

/**
 * Slide id the player shows for a requested slide.
 *
 * $slides is the set already loaded for this player: visible slides, in display
 * order. The request is a slideshow_slide id. Any other id opens the first slide.
 *
 * @param stdClass[] $slides Visible slides in display order.
 * @param int $requestedid slideshow_slide id from the slide parameter, or 0.
 * @return int Slide id to show, or 0 when $slides is empty.
 */
function slideshow_player_requested_slide_id(array $slides, int $requestedid): int {
    if (!$slides) {
        return 0;
    }
    if ($requestedid > 0) {
        foreach ($slides as $slide) {
            if ((int) $slide->id === $requestedid) {
                return $requestedid;
            }
        }
    }
    $first = reset($slides);
    return (int) $first->id;
}

/**
 * Player markup for one slide, including formatted body text and the slide image.
 *
 * @param stdClass $slide Slide row.
 * @param \context $context Module context.
 * @param bool $hidden True when this slide is not the one shown.
 * @return string
 */
function slideshow_render_player_slide(stdClass $slide, \context $context, bool $hidden = false): string {
    $layout = slideshow_normalize_layout($slide->layout ?? null);
    $content = '';
    $imageurl = null;
    $editorhtml = '';
    $credithtml = '';
    if ($layout !== MOD_SLIDESHOW_LAYOUT_TITLEONLY) {
        $content = file_rewrite_pluginfile_urls(
            (string) ($slide->content ?? ''),
            'pluginfile.php',
            $context->id,
            'mod_slideshow',
            'content',
            (int) $slide->id
        );
        $formatoptions = new stdClass();
        $formatoptions->overflowdiv = true;
        $formatoptions->context = $context;
        $content = format_text($content, (int) ($slide->contentformat ?? FORMAT_HTML), $formatoptions);
        $content = slideshow_balance_slide_html($content, (int) $slide->id);
    }
    if (slideshow_layout_shows_image($layout)) {
        $file = slideshow_get_slide_image_file($context, (int) $slide->id);
        if ($file !== null) {
            $imageurl = moodle_url::make_pluginfile_url(
                $context->id,
                'mod_slideshow',
                'image',
                (int) $slide->id,
                $file->get_filepath(),
                $file->get_filename()
            )->out(false);
            $editorhtml = slideshow_render_featured_image_editor($context, $file);
            if (slideshow_slide_shows_image_credit($slide)) {
                $credit = \mod_slideshow\featured_image_credit::for_file($slide, $file);
                $credithtml = $credit !== null
                    ? format_text($credit, FORMAT_HTML, ['context' => $context])
                    : \mod_slideshow\featured_image_credit::from_file_fields($file);
            }
        }
    }
    return slideshow_render_slide_html($slide, $content, $imageurl, $hidden, $editorhtml, $context, $credithtml);
}

/**
 * Save the title, layout, and image of an existing slide.
 *
 * Title only does not replace the stored body or image. Any other layout stores
 * the Moodle editor draft when content_editor is submitted.
 *
 * @param stdClass $slide Existing slideshow_slide row that belongs to this module.
 * @param \context $context Module context.
 * @param stdClass $data Submitted name, layout, image draft item id, and optional content_editor.
 * @return array{errors: array<string, string>, html?: string} Field errors, or rendered slide HTML when saved.
 */
function slideshow_save_quick_edit(stdClass $slide, \context $context, stdClass $data): array {
    global $DB;

    require_capability('mod/slideshow:manageslides', $context);

    $errors = [];
    $name = trim((string) ($data->name ?? ''));
    if ($name === '') {
        $errors['name'] = get_string('required');
    } else if (\core_text::strlen($name) > 255) {
        $errors['name'] = get_string('maximumchars', '', 255);
    }

    $layout = $data->layout ?? '';
    if (!is_string($layout) || !isset(slideshow_get_layouts()[$layout])) {
        $errors['layoutgroup'] = get_string('layoutinvalid', 'slideshow');
    }
    $editor = null;
    $usedixeo = !empty($data->dixeo);
    if ($errors === [] && $layout !== MOD_SLIDESHOW_LAYOUT_TITLEONLY) {
        if ($usedixeo) {
            $editor = [
                'text' => (string) ($data->dixeo_text ?? ''),
                'format' => (int) ($data->dixeo_format ?? FORMAT_HTML),
                'itemid' => (int) ($data->dixeo_itemid ?? 0),
            ];
        } else if (!isset($data->content_editor) || !is_array($data->content_editor)) {
            $errors['content_editor'] = get_string('contentrequired', 'slideshow');
        } else {
            $editor = $data->content_editor;
        }
        if ($editor !== null) {
            $contenterrors = slideshow_validate_slide_submission([
                'layout' => $layout,
                'content_editor' => $editor,
            ]);
            unset($contenterrors['layoutgroup']);
            $errors = array_merge($errors, $contenterrors);
        }
    }
    if ($errors !== []) {
        return ['errors' => $errors];
    }

    if ($layout !== MOD_SLIDESHOW_LAYOUT_TITLEONLY && $usedixeo) {
        slideshow_save_dixeo_slide_content($slide, $context, $data);
    }

    $data->name = $name;
    $data->id = (int) $slide->id;
    $record = slideshow_prepare_slide_save_record($data, (int) $slide->slideshow, false);
    $DB->update_record('slideshow_slide', $record);

    if ($record->layout !== MOD_SLIDESHOW_LAYOUT_TITLEONLY) {
        if (!$usedixeo) {
            $fromform = (object) [
                'content_editor' => [
                    'text' => (string) ($editor['text'] ?? ''),
                    'format' => (int) ($editor['format'] ?? FORMAT_HTML),
                    'itemid' => (int) ($editor['itemid'] ?? 0),
                ],
            ];
            $editoroptions = slideshow_get_editor_options($context);
            $fromform = file_postupdate_standard_editor(
                $fromform,
                'content',
                $editoroptions,
                $context,
                'mod_slideshow',
                'content',
                (int) $slide->id
            );
            $fromform->content = slideshow_sanitize_slide_content(
                (string) $fromform->content,
                (int) $fromform->contentformat
            );
            $DB->set_field('slideshow_slide', 'content', $fromform->content, ['id' => $slide->id]);
            $DB->set_field('slideshow_slide', 'contentformat', $fromform->contentformat, ['id' => $slide->id]);
        }

        file_save_draft_area_files(
            (int) ($data->image ?? 0),
            $context->id,
            'mod_slideshow',
            'image',
            (int) $slide->id,
            slideshow_get_image_file_options()
        );
    }

    $slideshow = $DB->get_record('slideshow', ['id' => $slide->slideshow], '*', MUST_EXIST);
    $updated = $DB->get_record('slideshow_slide', ['id' => $slide->id], '*', MUST_EXIST);
    $event = \mod_slideshow\event\slide_updated::create_from_slide($slideshow, $context, $updated);
    $event->trigger();

    return [
        'errors' => [],
        'html' => slideshow_render_player_slide($updated, $context, false),
        'name' => slideshow_get_slide_list_name($updated, MOD_SLIDESHOW_SLIDE_LIST_LABEL_MAX, $context),
        'preview' => slideshow_get_slide_list_preview_html($updated, $context),
    ];
}

/**
 * Store slide HTML from the embedded Dixeo editor, including its draft files.
 *
 * Called before the title and layout update. The adapter rewrites the slide row
 * from the record it loaded, so name and layout are written after this returns.
 *
 * @param stdClass $slide Existing slideshow_slide row.
 * @param \context $context Module context.
 * @param stdClass $data Dixeo editor text, format, draft item id, and session id.
 */
function slideshow_save_dixeo_slide_content(stdClass $slide, \context $context, stdClass $data): void {
    global $CFG, $DB;

    if (!class_exists(\local_dixeo_editor\activity\activity_adapter_factory::class)) {
        throw new \moodle_exception('invalidaccessparameter');
    }

    require_once($CFG->dirroot . '/mod/page/locallib.php');

    $cm = get_coursemodule_from_instance('slideshow', $slide->slideshow, 0, false, MUST_EXIST);
    $factory = new \local_dixeo_editor\activity\activity_adapter_factory($DB);
    $adapter = $factory->create((int) $cm->id, (int) $slide->id);
    $sessionid = (int) ($data->editorsessionid ?? 0);
    $adapter->save_content(
        (string) ($data->dixeo_text ?? ''),
        (int) ($data->dixeo_format ?? FORMAT_HTML),
        (int) ($data->dixeo_itemid ?? 0),
        page_get_editor_options($context),
        $sessionid > 0 ? $sessionid : null
    );
}

/**
 * Miniature of one slide for the slides management list.
 *
 * Uses the player markup, scaled by CSS. An image is the cached thumb preview, not the original file.
 *
 * @param stdClass $slide Slide row.
 * @param \context $context Module context.
 * @return string
 */
function slideshow_get_slide_list_preview_html(stdClass $slide, \context $context): string {
    $layout = slideshow_normalize_layout($slide->layout ?? null);
    $content = '';
    $imageurl = null;
    if ($layout !== MOD_SLIDESHOW_LAYOUT_TITLEONLY) {
        $content = file_rewrite_pluginfile_urls(
            (string) ($slide->content ?? ''),
            'pluginfile.php',
            $context->id,
            'mod_slideshow',
            'content',
            (int) $slide->id
        );
        $formatoptions = new stdClass();
        $formatoptions->overflowdiv = false;
        $formatoptions->context = $context;
        $content = format_text($content, (int) ($slide->contentformat ?? FORMAT_HTML), $formatoptions);
        $content = slideshow_balance_slide_html($content, (int) $slide->id);
    }
    if (slideshow_layout_shows_image($layout)) {
        $imageurl = slideshow_get_slide_image_url($context, (int) $slide->id, true);
    }

    $slidehtml = slideshow_render_slide_html($slide, $content, $imageurl, false, '', $context);
    $scaled = html_writer::div($slidehtml, 'slideshow-container slide-list-thumb-scale');
    return html_writer::div($scaled, 'slide-list-thumb', ['aria-hidden' => 'true']);
}

/**
 * Label for one slide on the slides management list (slides.php).
 *
 * Prefers the stored slide name (set by the slide form or AI generation), then the
 * first heading in the HTML content, then a short plain-text excerpt.
 *
 * @param stdClass $slide slideshow_slide row (name, content).
 * @param int $maxlength Maximum characters (multibyte-safe).
 * @param \context|null $context Module context used to format the stored name.
 * @return string Plain-text label for display.
 */
function slideshow_get_slide_list_name(
    stdClass $slide,
    int $maxlength = MOD_SLIDESHOW_SLIDE_LIST_LABEL_MAX,
    ?\context $context = null
): string {
    $storedname = trim((string) ($slide->name ?? ''));
    if ($storedname !== '') {
        $nameoptions = $context ? ['context' => $context] : [];
        return slideshow_truncate_slide_list_label(format_string($storedname, true, $nameoptions), $maxlength);
    }

    $content = (string) ($slide->content ?? '');
    if (trim($content) === '') {
        return get_string('slideslistnotitle', 'mod_slideshow');
    }

    $heading = slideshow_extract_first_heading_text($content);
    if ($heading !== '') {
        return slideshow_truncate_slide_list_label($heading, $maxlength);
    }

    $excerpt = slideshow_plain_text_excerpt($content, $maxlength);
    if ($excerpt !== '') {
        return $excerpt;
    }

    return get_string('slideslistnotitle', 'mod_slideshow');
}

/**
 * Extract plain text from the first h1–h6 in HTML (document order).
 *
 * @param string $html Slide HTML.
 * @return string Heading text or empty string.
 */
function slideshow_extract_first_heading_text(string $html): string {
    if (trim($html) === '') {
        return '';
    }

    if (preg_match('/<h[1-6]\b[^>]*>(.*?)<\/h[1-6]>/is', $html, $matches)) {
        $text = html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    return '';
}

/**
 * Plain-text excerpt from HTML for slide list labels.
 *
 * @param string $html Slide HTML.
 * @param int $maxlength Maximum characters.
 * @return string
 */
function slideshow_plain_text_excerpt(string $html, int $maxlength): string {
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if ($text === '') {
        return '';
    }
    return slideshow_truncate_slide_list_label($text, $maxlength);
}

/**
 * Truncate a slide list label with an ellipsis when needed.
 *
 * @param string $text Label text.
 * @param int $maxlength Maximum characters.
 * @return string
 */
function slideshow_truncate_slide_list_label(string $text, int $maxlength): string {
    if ($maxlength <= 0) {
        return '';
    }
    if (core_text::strlen($text) <= $maxlength) {
        return $text;
    }
    if ($maxlength === 1) {
        return '…';
    }
    return core_text::substr($text, 0, $maxlength - 1) . '…';
}

/**
 * Normalise slide HTML so unmatched closing tags cannot break ancestors (slideshow wrapper, watermark, controls).
 *
 * Parsed inside a single synthetic root; libxml repairs typical editor/paste damage (for example stray closing div tags).
 * Repairs structure only; slide HTML is cleaned by format_text before this runs.
 *
 * @param string $html HTML fragment (e.g. output of format_text).
 * @param int $slideid Slide row id (used for a stable wrapper id while parsing).
 * @return string Normalised HTML, or original string if parsing fails.
 */
function slideshow_balance_slide_html(string $html, int $slideid): string {
    if (trim($html) === '') {
        return $html;
    }

    $wrapperid = 'slideshow-slide-frag-' . $slideid;
    $wrapped = '<div id="' . $wrapperid . '">' . $html . '</div>';

    $doc = new \DOMDocument();
    $useerrors = libxml_use_internal_errors(true);
    libxml_clear_errors();
    // Repair fragment; suppress libxml warnings for malformed legacy content.
    @$doc->loadHTML(
        '<?xml encoding="UTF-8"?>' . $wrapped,
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors($useerrors);

    $root = $doc->getElementById($wrapperid);
    if ($root === null) {
        $doc2 = new \DOMDocument();
        $useerrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        @$doc2->loadHTML('<?xml encoding="UTF-8"?>' . $wrapped);
        libxml_clear_errors();
        libxml_use_internal_errors($useerrors);
        $xpath = new \DOMXPath($doc2);
        $nodes = $xpath->query('//*[@id="' . $wrapperid . '"]');
        if ($nodes !== false && $nodes->length > 0) {
            $root = $nodes->item(0);
            $doc = $doc2;
        }
    }

    if ($root === null) {
        return $html;
    }

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return $out;
}

/**
 * Process a manageslides AJAX mutation.
 *
 * Mutation events are emitted only after a confirmed successful change.
 *
 * @param string $action One of reorder, delete, show, hide.
 * @param stdClass $slide Slide record being mutated.
 * @param stdClass $slideshow Parent slideshow instance.
 * @param context $context Module context.
 * @param int $neworder Target 0-based position for reorder (0 .. number of slides - 1).
 * @return array JSON-serializable response payload, or empty array for unknown actions.
 * @throws \invalid_parameter_exception When the reorder target position is out of range.
 */
function slideshow_process_ajax_action(
    string $action,
    stdClass $slide,
    stdClass $slideshow,
    context $context,
    int $neworder = 0
): array {
    global $DB;

    $slideid = (int) $slide->id;

    switch ($action) {
        case 'reorder':
            // The slide that moves is always the authorised $slide; its current position is
            // derived from the stored order, never from the client.
            $records = $DB->get_records('slideshow_slide', ['slideshow' => $slide->slideshow], 'sortorder ASC, id ASC');
            $maxposition = count($records) - 1;
            if ($neworder < 0 || $neworder > $maxposition) {
                throw new \invalid_parameter_exception('Invalid target position');
            }

            $orderedids = array_map('intval', array_keys($records));
            $orderedids = array_values(array_diff($orderedids, [$slideid]));
            array_splice($orderedids, $neworder, 0, [$slideid]);

            $success = true;
            $transaction = $DB->start_delegated_transaction();
            foreach ($orderedids as $position => $id) {
                if ((int) $records[$id]->sortorder === $position) {
                    continue;
                }
                $update = (object) ['id' => $id, 'sortorder' => $position];
                if (!$DB->update_record('slideshow_slide', $update)) {
                    $success = false;
                    break;
                }
            }

            if ($success) {
                $transaction->allow_commit();
                $movedslide = $DB->get_record('slideshow_slide', ['id' => $slideid], '*', MUST_EXIST);
                $event = \mod_slideshow\event\slides_reordered::create_from_slide($slideshow, $context, $movedslide);
                $event->trigger();
            }
            // Uncommitted delegated transaction rolls back on dispose.

            return [
                'slide' => $slideid,
                'result' => $success,
            ];

        case 'delete':
            // Keep a snapshot for the event; emit only after a confirmed delete.
            $slidesnapshot = clone $slide;
            $transaction = $DB->start_delegated_transaction();

            $fs = get_file_storage();
            $fs->delete_area_files($context->id, 'mod_slideshow', 'content', $slideid);
            // The featured image shares the slide itemid, so delete it with the slide.
            $fs->delete_area_files($context->id, 'mod_slideshow', 'image', $slideid);

            $deleted = $DB->delete_records('slideshow_slide', ['id' => $slideid]);

            // Renumber sort order after delete.
            $renumbered = false;
            if ($deleted) {
                $sql = "UPDATE {slideshow_slide} SET sortorder = sortorder -1
                           WHERE slideshow = ? AND sortorder > ?";
                $renumbered = $DB->execute($sql, [$slide->slideshow, $slide->sortorder]);
            }

            $success = $deleted && $renumbered;
            if ($success) {
                $transaction->allow_commit();
                $event = \mod_slideshow\event\slide_deleted::create_from_slide(
                    $slideshow,
                    $context,
                    $slidesnapshot
                );
                $event->trigger();
            }

            return [
                'slide' => $slideid,
                'result' => $success,
            ];

        case 'show':
        case 'hide':
            $slide->hidden = $action == 'hide' ? 1 : 0;
            $updated = $DB->update_record('slideshow_slide', $slide);

            if ($updated) {
                $event = \mod_slideshow\event\slide_visibility_updated::create_from_slide(
                    $slideshow,
                    $context,
                    $slide
                );
                $event->trigger();
            }

            return [
                'slide' => $slideid,
                'action' => $action,
                'result' => $updated,
            ];

        default:
            return [];
    }
}
