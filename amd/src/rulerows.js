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
 * The marking rule rows of the question form: fill blank rows, share the
 * weights evenly and show the running total.
 *
 * The rows are ordinary formslib repeat elements (ruletype[i], ruleconfig[i],
 * rulefraction[i], rulefeedback[i]); this module only sets their values, so
 * saving and validation are unchanged.
 *
 * @module     qtype_graph/rulerows
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {evenWeights, ruleKey} from 'qtype_graph/suggest';

export default class RuleRows {
    /**
     * @param {HTMLFormElement} form
     * @param {object} strings total(percent) => text, shareevenly
     */
    constructor(form, strings) {
        this.form = form;
        this.strings = strings;
        this.addTotal();
        form.addEventListener('change', (e) => {
            if (/^rule(type|fraction)\[/.test(e.target.name || '')) {
                this.updateTotal();
            }
        });
    }

    /**
     * Stable key for a rule, to spot ones already added.
     *
     * @param {string} type
     * @param {object} config
     * @returns {string}
     */
    static key(type, config) {
        return ruleKey(type, config);
    }

    /**
     * The rule rows, in order.
     *
     * @returns {Array} {index, type, config, fraction}
     */
    rows() {
        return [...this.form.querySelectorAll('select[name^="ruletype["]')].map((type) => {
            const index = Number(type.name.match(/\[(\d+)\]/)[1]);
            return {
                index,
                type,
                config: this.form.elements[`ruleconfig[${index}]`],
                fraction: this.form.elements[`rulefraction[${index}]`],
            };
        }).sort((a, b) => a.index - b.index);
    }

    /**
     * Keys of the rules already in the form.
     *
     * @returns {Set<string>}
     */
    existingKeys() {
        const keys = new Set();
        this.rows().filter((r) => r.type.value !== '').forEach((r) => {
            try {
                keys.add(ruleKey(r.type.value, JSON.parse(r.config.value)));
            } catch (e) {
                // Rules with invalid JSON are left for the server to report.
            }
        });
        return keys;
    }

    /**
     * Put rules into blank rows.
     *
     * @param {Array} rules {type, config}
     * @returns {number} how many fitted
     */
    add(rules) {
        const blank = this.rows().filter((r) => r.type.value === '' && r.config.value.trim() === '');
        let added = 0;
        rules.forEach((rule) => {
            const row = blank.shift();
            if (!row) {
                return;
            }
            row.type.value = rule.type;
            row.config.value = JSON.stringify(rule.config);
            if (typeof rule.fraction === 'number') {
                const option = [...row.fraction.options].find((o) => Math.abs(parseFloat(o.value) - rule.fraction) < 1e-6);
                if (option) {
                    row.fraction.value = option.value;
                }
            }
            if (rule.feedback) {
                this.setFeedback(row.index, rule.feedback);
            }
            row.type.dispatchEvent(new Event('change', {bubbles: true}));
            added++;
        });
        return added;
    }

    /**
     * Clear every rule row, including its feedback, then fill rows with these rules.
     *
     * @param {Array} rules {type, config}
     * @returns {number} how many fitted
     */
    replace(rules) {
        this.rows().forEach((r) => {
            r.type.value = '';
            r.config.value = '';
            r.fraction.value = r.fraction.options[0].value;
            this.setFeedback(r.index, '');
        });
        const added = this.add(rules);
        this.updateTotal();
        return added;
    }

    /**
     * Set a rule's "feedback if not met", in its editor if it has one.
     *
     * @param {number} index rule row
     * @param {string} text plain text
     */
    setFeedback(index, text) {
        const feedback = this.form.elements[`rulefeedback[${index}][text]`];
        if (!feedback) {
            return;
        }
        const html = text ? `<p>${text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')}</p>` : '';
        const editor = window.tinymce && window.tinymce.get(feedback.id);
        if (editor) {
            editor.setContent(html);
        }
        feedback.value = html;
    }

    /**
     * Give every rule in use the same weight, adding up to 100%.
     */
    shareEvenly() {
        const used = this.rows().filter((r) => r.type.value !== '');
        if (!used.length) {
            return;
        }
        const options = [...used[0].fraction.options];
        const allowed = options.map((o) => parseFloat(o.value)).filter((v) => v > 0);
        evenWeights(used.length, allowed).forEach((weight, i) => {
            const option = options.find((o) => parseFloat(o.value) === weight);
            used[i].fraction.value = option.value;
        });
        this.updateTotal();
    }

    /**
     * Add the total line and the share button at the top of the rules section.
     */
    addTotal() {
        const first = this.rows()[0];
        if (!first) {
            return;
        }
        const row = first.type.closest('.fitem') || first.type.parentNode;
        this.totalbox = document.createElement('div');
        this.totalbox.className = 'qtype_graph-ruletotal d-flex align-items-center gap-2 mb-3';
        this.totaltext = document.createElement('span');
        this.totaltext.setAttribute('aria-live', 'polite');
        const share = document.createElement('button');
        share.type = 'button';
        share.className = 'btn btn-secondary btn-sm';
        share.textContent = this.strings.shareevenly;
        share.addEventListener('click', () => this.shareEvenly());
        this.totalbox.append(this.totaltext, share);
        row.before(this.totalbox);
        this.updateTotal();
    }

    /**
     * Show the total weight of rules in use, flagged when it is not 100%.
     */
    updateTotal() {
        if (!this.totaltext) {
            return;
        }
        const total = this.rows().filter((r) => r.type.value !== '')
            .reduce((sum, r) => sum + (parseFloat(r.fraction.value) || 0), 0);
        const percent = Math.round(total * 100000) / 1000;
        const ok = Math.abs(total - 1) < 1e-6;
        this.totaltext.textContent = this.strings.total(percent);
        this.totaltext.className = ok ? 'text-success' : 'text-danger fw-bold';
    }
}
