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
 * Moves section navigation controls into the course section page header.
 *
 * @module     layout_sectionnavigation/movenavigation
 * @copyright  2026 Didactika.org
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import $ from 'jquery';

/**
 * Detaches the section navigation element from its original location
 * and appends it into the header actions container.
 */
const moveSectionNav = () => {
    const $nav = $('.section-navigation.navigationtitle');
    if (!$nav.length) {
        return;
    }
    $nav.detach();

    const $target = $('#page-header .sectionname');
    if ($target.length) {
        $target.append($nav);
        $nav.attr('style', 'display: flex !important;');
        $('.header-container').addClass('w-100');
    }
};

/**
 * Module entry point. Called by Moodle when initializing the AMD module.
 */
export const init = () => {
    moveSectionNav();
};
