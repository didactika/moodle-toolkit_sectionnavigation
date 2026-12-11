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

namespace layout_sectionnavigation;

use context_course;
use core_courseformat\base as course_format;
use format_toolkit\features\view_base;
use moodle_url;
use renderer_base;
use section_info;
use stdClass;

/**
 * Exclusive single-section navigation course view subplugin.
 *
 * Redirects course main entry to the first visible section, moves section navigation
 * controls into the page header, simplifies activity cards, and streams course index
 * completion indicators.
 *
 * @package    layout_sectionnavigation
 * @copyright  2026 Didactika.org
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feature extends view_base {
    /** @var array<string, stdClass> Cached exported section navigation payloads per course:sectionno. */
    private array $navcache = [];

    /**
     * Section navigation view supports editing mode.
     *
     * @return bool
     */
    public function supports_editing(): bool {
        return true;
    }

    /**
     * Capability required to assign this view in course settings.
     *
     * @return string|null
     */
    public function get_required_capability(): ?string {
        return 'layout/sectionnavigation:use';
    }

    /**
     * Returns body CSS classes applied when this view is active.
     *
     * @return string[]
     */
    public function get_body_classes(): array {
        return ['toolkit-view-sectionnavigation', 'section_navigation_view'];
    }

    /**
     * Returns relative AMD modules bundled by this view.
     *
     * @return string[]
     */
    public function get_amd_modules(): array {
        return [
            'movenavigation',
            'courseindex/placeholder',
            'courseindex/cm',
        ];
    }

    /**
     * Returns relative Mustache templates preloaded into core/templates client cache.
     *
     * @return string[]
     */
    public function get_js_templates(): array {
        return [
            'courseindex/courseindex',
            'courseindex/section',
            'courseindex/cm',
            'courseindex/cmcompletion',
        ];
    }

    /**
     * Runs page redirects and UI adjustments before HTTP headers when this view is active.
     *
     * @param stdClass $course Current course record.
     */
    public function before_http_headers_for_view(stdClass $course): void {
        global $CFG, $DB, $PAGE;

        if (!empty($PAGE) && $PAGE->pagetype === 'course-view-toolkit') {
            $firstsectionid = $this->get_first_visible_section_id($course);
            if ($firstsectionid) {
                redirect(new moodle_url('/course/section.php', ['id' => $firstsectionid]));
            }
        }

        if (is_object($PAGE)) {
            $requires = ($PAGE instanceof \moodle_page) ? $PAGE->requires : ($PAGE->requires ?? null);
            if (!empty($requires)) {
                $jscode = "document.addEventListener('DOMContentLoaded', function () {
                var nav = document.querySelector('.secondary-navigation');
                if (nav) {
                    nav.remove();
                }
            });";
                $requires->js_init_code($jscode);
            }
        }

        $pagecm = is_object($PAGE)
            ? (($PAGE instanceof \moodle_page) ? $PAGE->cm : ($PAGE->cm ?? null))
            : null;
        if (!empty($pagecm) && !empty($pagecm->instance) && $pagecm->modname === 'url') {
            $pagecontext = ($PAGE instanceof \moodle_page) ? $PAGE->context : ($PAGE->context ?? null);
            if ($pagecontext && !has_capability('moodle/course:manageactivities', $pagecontext)) {
                $urlrecord = $DB->get_record('url', ['id' => $pagecm->instance], '*', IGNORE_MISSING);
                if ($urlrecord) {
                    require_once($CFG->dirroot . '/mod/url/locallib.php');
                    $fullurl = str_replace('&amp;', '&', url_get_full_url($urlrecord, $pagecm, $course));
                    redirect($fullurl);
                }
            }
        }
    }

    /**
     * Populates section navigation and selector data on single-section pages.
     *
     * @param stdClass $data Content template data object.
     * @param renderer_base $output Current renderer instance.
     * @param course_format $format Current course format instance.
     */
    public function export_content_data(stdClass $data, renderer_base $output, course_format $format): void {
        if ($format->get_sectionid()) {
            $singlesectionnum = $format->get_sectionnum();
            $sectionnavclass = $format->get_output_classname('content\\sectionnavigation');
            $sectionselectorclass = $format->get_output_classname('content\\sectionselector');

            $sectionnavigation = new $sectionnavclass($format, $singlesectionnum);
            $data->sectionnavigation = $sectionnavigation->export_for_template($output);

            $sectionselector = new $sectionselectorclass($format, $sectionnavigation);
            $data->sectionselector = $sectionselector->export_for_template($output);
        }
    }

    /**
     * Exports previous/next section navigation data skipping delegated subsections.
     *
     * @param course_format $format Current course format instance.
     * @param int $sectionno Current section number.
     * @param renderer_base $output Current renderer instance.
     * @return stdClass|null
     */
    public function export_sectionnavigation_data(
        course_format $format,
        int $sectionno,
        renderer_base $output
    ): ?stdClass {
        global $USER;

        $course = $format->get_course();
        $cachekey = "{$course->id}:{$sectionno}";
        if (isset($this->navcache[$cachekey])) {
            return $this->navcache[$cachekey];
        }

        $context = context_course::instance($course->id);
        $modinfo = $format->get_modinfo();
        $sections = $modinfo->get_section_info_all();

        $canviewhidden = has_capability('moodle/course:viewhiddensections', $context, $USER);
        $currentsectioninfo = $sections[$sectionno] ?? null;

        $data = (object)[
            'previousurl' => '',
            'nexturl' => '',
            'larrow' => $output->larrow(),
            'rarrow' => $output->rarrow(),
            'currentsection' => $sectionno,
            'issubsection' => $this->is_subsection($currentsectioninfo),
        ];

        $this->populate_previous_section($data, $sectionno, $sections, $course, $canviewhidden);
        $this->populate_next_section($data, $sectionno, $sections, $course, $canviewhidden);

        $this->navcache[$cachekey] = $data;
        return $data;
    }

    /**
     * Returns the section ID of the first visible section in the course.
     *
     * @param stdClass $course Course record.
     * @return int|null Section ID, or null if none visible.
     */
    private function get_first_visible_section_id(stdClass $course): ?int {
        global $DB;

        $sections = $DB->get_records('course_sections', ['course' => $course->id], 'section ASC');
        foreach ($sections as $section) {
            if (!$section->visible) {
                continue;
            }
            return (int)$section->id;
        }
        return null;
    }

    /**
     * Checks whether the given section is a delegated subsection module.
     *
     * @param section_info|null $section Section info object.
     * @return bool
     */
    private function is_subsection(?section_info $section): bool {
        return !empty($section) && !empty($section->component) && $section->component === 'mod_subsection';
    }

    /**
     * Populates the previous section navigation link on the exported data object.
     *
     * @param stdClass $data Export data object passed by reference.
     * @param int $sectionno Current section number.
     * @param section_info[] $sections Course section_info list.
     * @param stdClass $course Course record.
     * @param bool $canviewhidden Whether the user can view hidden sections.
     */
    private function populate_previous_section(
        stdClass &$data,
        int $sectionno,
        array $sections,
        stdClass $course,
        bool $canviewhidden
    ): void {
        $back = $sectionno - 1;

        while ($back >= 0 && empty($data->previousurl)) {
            $section = $sections[$back] ?? null;
            if (!$section || $this->is_subsection($section)) {
                $back--;
                continue;
            }

            if ($canviewhidden || $section->uservisible) {
                if (!$section->visible) {
                    $data->previoushidden = true;
                }
                $data->previousname = get_section_name($course, $section);
                $data->previousurl = course_get_url($course, $back, ['navigation' => true]);
                $data->hasprevious = true;
            }
            $back--;
        }
    }

    /**
     * Populates the next section navigation link on the exported data object.
     *
     * @param stdClass $data Export data object passed by reference.
     * @param int $sectionno Current section number.
     * @param section_info[] $sections Course section_info list.
     * @param stdClass $course Course record.
     * @param bool $canviewhidden Whether the user can view hidden sections.
     */
    private function populate_next_section(
        stdClass &$data,
        int $sectionno,
        array $sections,
        stdClass $course,
        bool $canviewhidden
    ): void {
        $forward = $sectionno + 1;
        $numsections = course_get_format($course)->get_last_section_number();

        while ($forward <= $numsections && empty($data->nexturl)) {
            $section = $sections[$forward] ?? null;
            if (!$section || $this->is_subsection($section)) {
                $forward++;
                continue;
            }

            if ($canviewhidden || $section->uservisible) {
                if (!$section->visible) {
                    $data->nexthidden = true;
                }
                $data->nextname = get_section_name($course, $section);
                $data->nexturl = course_get_url($course, $forward, ['navigation' => true]);
                $data->hasnext = true;
            }
            $forward++;
        }
    }
}
