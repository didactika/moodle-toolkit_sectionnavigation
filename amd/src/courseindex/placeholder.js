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
 * Course index placeholder replacer for section navigation view.
 *
 * @module     layout_sectionnavigation/courseindex/placeholder
 * @class      layout_sectionnavigation/courseindex/placeholder
 * @copyright  2021 Ferran Recio <ferran@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import Templates from 'core/templates';
import {getCurrentCourseEditor} from 'core_courseformat/courseeditor';
import Pending from 'core/pending';
import Renderer from 'core/local/templates/renderer';
import Config from 'core/config';

const STORAGE_KEY = 'courseIndex_sectionnavigation';

/**
 * Seeds Moodle's template loader cache synchronously from inline preloaded templates.
 */
const seedPreloadedTemplates = () => {
    const preloaded = window.__formatToolkitTemplates || {};
    const Loader = Renderer.getLoader();
    Object.keys(preloaded).forEach((name) => {
        const key = Loader.getSearchKey(Config.theme, name);
        if (!Loader.hasTemplateInCache(key)) {
            delete Loader.templatePromises[key];
            delete Loader.cachePartialPromises[key];
            Loader.setTemplateInCache(key, preloaded[name]);
        }
    });
};

export default class Component extends BaseComponent {
    /**
     * Static method to create a component instance from the mustache template.
     *
     * @param {element|string} target the DOM main element or its ID
     * @param {object} selectors optional css selector overrides
     * @return {Component}
     */
    static init(target, selectors) {
        return new Component({
            element: document.getElementById(target),
            reactive: getCurrentCourseEditor(),
            selectors,
        });
    }

    /**
     * Component creation hook.
     */
    create() {
        this.pendingContent = new Pending(`layout_sectionnavigation/placeholder:loadcourseindex`);
    }

    /**
     * Initial state ready method.
     *
     * @param {object} state the initial state
     */
    async stateReady(state) {
        if (!this.loadStaticContent()) {
            await this.loadTemplateContent(state);
        }
    }

    /**
     * Load the course index from the session storage if any.
     *
     * @return {boolean} true if the static version is loaded from the session
     */
    loadStaticContent() {
        const index = this.reactive.getStorageValue(STORAGE_KEY);
        if (index.html && index.js) {
            Templates.replaceNode(this.element, index.html, index.js);
            this.pendingContent.resolve();
            return true;
        }
        return false;
    }

    /**
     * Load the course index template.
     *
     * @param {Object} state the initial state
     */
    async loadTemplateContent(state) {
        const exporter = this.reactive.getExporter();
        const data = exporter.course(state);
        try {
            seedPreloadedTemplates();
            const {html, js} = await Templates.renderForPromise(
                'layout_sectionnavigation/courseindex/courseindex',
                data
            );
            Templates.replaceNode(this.element, html, js);
            this.pendingContent.resolve();
            this.reactive.setStorageValue(STORAGE_KEY, {html, js});
        } catch (error) {
            this.pendingContent.resolve(error);
            throw error;
        }
    }
}
