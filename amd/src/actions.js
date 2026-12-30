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
 * Dashboard quick actions: "Send nudge" and "Mark as contacted", each behind a modal.
 *
 * Written as a plain AMD module so the plugin ships without a Node build step;
 * amd/build/actions.min.js is a copy of this file.
 *
 * @module     block_earlywarning/actions
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([
    'core/modal_save_cancel',
    'core/modal_events',
    'core/templates',
    'core/ajax',
    'core/notification',
    'core/toast',
    'core/str'
], function(ModalSaveCancelModule, ModalEventsModule, TemplatesModule, Ajax, NotificationModule, Toast, Str) {
    'use strict';

    var ModalSaveCancel = ModalSaveCancelModule.default || ModalSaveCancelModule;
    var ModalEvents = ModalEventsModule.default || ModalEventsModule;
    var Templates = TemplatesModule.default || TemplatesModule;
    var Notification = NotificationModule.default || NotificationModule;
    var getString = Str.getString || (Str.default && Str.default.getString);

    var courseId = 0;

    /**
     * Show the "contacted on" line in the row after a successful action.
     *
     * @param {HTMLElement} row
     * @param {String} date
     */
    var markRow = function(row, date) {
        var region = row.querySelector('[data-region="lastcontact"]');
        if (!region) {
            return;
        }
        getString('contacted', 'block_earlywarning', date).then(function(text) {
            region.querySelector('[data-region="lastcontact-text"]').textContent = text;
            region.hidden = false;
            return text;
        }).catch(Notification.exception);
    };

    /**
     * Open a save/cancel modal and run onSave with its root element when confirmed.
     *
     * @param {Promise} title
     * @param {Promise} body
     * @param {Promise} saveLabel
     * @param {Function} onSave returns a Promise; the modal closes when it resolves.
     * @returns {Promise}
     */
    var openModal = function(title, body, saveLabel, onSave) {
        var handleSave = function(modal, e) {
            e.preventDefault();
            var saveButton = modal.getFooter().find('[data-action="save"]');
            saveButton.prop('disabled', true);
            onSave(modal.getBody()[0]).then(function() {
                modal.destroy();
                return null;
            }).catch(function(err) {
                saveButton.prop('disabled', false);
                Notification.exception(err);
            });
        };
        return ModalSaveCancel.create({
            title: title,
            body: body,
            buttons: {save: saveLabel},
            removeOnClose: true,
            show: true
        }).then(function(modal) {
            modal.getRoot().on(ModalEvents.save, function(e) {
                handleSave(modal, e);
            });
            modal.getRoot().on(ModalEvents.shown, function() {
                var field = modal.getBody()[0].querySelector('textarea');
                if (field) {
                    field.focus();
                }
            });
            return modal;
        });
    };

    /**
     * Nudge flow: editable message, sent as the teacher via the message API.
     *
     * @param {HTMLElement} row
     * @param {HTMLElement} button
     */
    var nudge = function(row, button) {
        var name = row.dataset.fullname;
        var userId = parseInt(row.dataset.userid, 10);
        var avatar = row.querySelector('.block_earlywarning-avatar');
        var reasons = row.querySelector('.block_earlywarning-reasons');
        var body = Templates.render('block_earlywarning/nudge_body', {
            fullname: name,
            text: button.dataset.nudgetext,
            userpicture: avatar ? avatar.innerHTML : '',
            reasonshtml: reasons ? reasons.innerHTML : ''
        });
        openModal(getString('nudge_title', 'block_earlywarning', name), body, getString('nudge_send', 'block_earlywarning'),
            function(root) {
                var text = root.querySelector('textarea').value.trim();
                if (!text) {
                    root.querySelector('textarea').classList.add('is-invalid');
                    return Promise.reject(new Error('Message is empty'));
                }
                return Ajax.call([{
                    methodname: 'block_earlywarning_send_nudge',
                    args: {courseid: courseId, userid: userId, message: text}
                }])[0].then(function(result) {
                    markRow(row, result.lastcontact);
                    return getString('nudge_sent', 'block_earlywarning', name);
                }).then(function(msg) {
                    (Toast.add || Toast.default.add)(msg, {type: 'success'});
                    return msg;
                });
            }).catch(Notification.exception);
    };

    /**
     * Contact flow: free-text note, stored in the contact log.
     *
     * @param {HTMLElement} row
     */
    var contact = function(row) {
        var name = row.dataset.fullname;
        var userId = parseInt(row.dataset.userid, 10);
        openModal(getString('contact_title', 'block_earlywarning', name),
            Templates.render('block_earlywarning/contact_body', {fullname: name}),
            getString('markcontacted', 'block_earlywarning'),
            function(root) {
                return Ajax.call([{
                    methodname: 'block_earlywarning_mark_contacted',
                    args: {courseid: courseId, userid: userId, note: root.querySelector('textarea').value}
                }])[0].then(function(result) {
                    markRow(row, result.lastcontact);
                    return getString('contact_saved', 'block_earlywarning', name);
                }).then(function(msg) {
                    (Toast.add || Toast.default.add)(msg, {type: 'success'});
                    return msg;
                });
            }).catch(Notification.exception);
    };

    return {
        /**
         * Wire up the dashboard buttons.
         *
         * @param {Number} id Course id.
         */
        init: function(id) {
            courseId = id;
            var root = document.querySelector('.block_earlywarning-dashboard');
            if (!root) {
                return;
            }
            root.addEventListener('click', function(e) {
                var button = e.target.closest('[data-action="nudge"], [data-action="contact"]');
                if (!button) {
                    return;
                }
                e.preventDefault();
                var row = button.closest('tr[data-userid]');
                if (button.dataset.action === 'nudge') {
                    nudge(row, button);
                } else {
                    contact(row);
                }
            });
        }
    };
});
