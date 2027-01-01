<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Inbox
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Html\KunenaNonce;

/*
 * The variables of the plugin: Inbox::render() sets them and includes this file.
 */

/** @var int $messages The private messages are on (1) or off (0). */
/** @var int $notifications The notifications are on (1) or off (0). */
/** @var int $attachments The files of a message are allowed (1) or not (0). */
/** @var int $toId The user to whom the form writes a new message, or 0. */
/** @var string $toName The name of that user, or ''. */
/** @var string $token The form token of the session. */
/** @var string $ajax The address of com_ajax of the plugin. */
/** @var bool $emailOn The user also gets an e-mail of a new message. */
/** @var int $openId The entry which the page opens (the link of a live notice), or 0. */
/** @var string $userSearch The address of the search of the names of the users (user-autocomplete.js). */

// The icons (of Bootstrap Icons, MIT): drawn in the colour of the text.
$icon = static fn (string $path, int $size = 16): string => '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size
    . '" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">' . $path . '</svg>';
$icons = [
    'attach' => $icon('<path d="M4.5 3a2.5 2.5 0 0 1 5 0v9a1.5 1.5 0 0 1-3 0V5a.5.5 0 0 1 1 0v7a.5.5 0 0 0 1 0V3a1.5 1.5 0 1 0-3 0v9a2.5 2.5 0 0 0 5 0V5a.5.5 0 0 1 1 0v7a3.5 3.5 0 1 1-7 0z"/>', 14),
    'clip'   => $icon('<path d="M4.5 3a2.5 2.5 0 0 1 5 0v9a1.5 1.5 0 0 1-3 0V5a.5.5 0 0 1 1 0v7a.5.5 0 0 0 1 0V3a1.5 1.5 0 1 0-3 0v9a2.5 2.5 0 0 0 5 0V5a.5.5 0 0 1 1 0v7a3.5 3.5 0 1 1-7 0z"/>', 18),
    'bell'   => $icon('<path d="M8 16a2 2 0 0 0 2-2H6a2 2 0 0 0 2 2m.995-14.901a1 1 0 1 0-1.99 0A5 5 0 0 0 3 6c0 1.098-.5 6-2 7h14c-1.5-1-2-5.902-2-7 0-2.42-1.72-4.44-4.005-4.901"/>', 10),
    'back'   => $icon('<path fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 0 1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 8.5H14.5A.5.5 0 0 0 15 8"/>'),
    'send'   => $icon('<path d="M15.854.146a.5.5 0 0 1 .11.54l-5.819 14.547a.75.75 0 0 1-1.329.124l-3.178-4.995L.643 7.184a.75.75 0 0 1 .124-1.33L15.314.037a.5.5 0 0 1 .54.11ZM6.636 10.07l2.761 4.338L14.13 2.576zm6.787-8.201L1.591 6.602l4.339 2.76z"/>', 14),
];
$pencil = $icon('<path d="M15.502 1.94a.5.5 0 0 1 0 .706L14.459 3.69l-2-2L13.502.646a.5.5 0 0 1 .707 0l1.293 1.293zm-1.75 2.456-2-2L4.939 9.21a.5.5 0 0 0-.121.196l-.805 2.414a.25.25 0 0 0 .316.316l2.414-.805a.5.5 0 0 0 .196-.12l6.813-6.814z"/><path fill-rule="evenodd" d="M1 13.5A1.5 1.5 0 0 0 2.5 15h11a1.5 1.5 0 0 0 1.5-1.5v-6a.5.5 0 0 0-1 0v6a.5.5 0 0 1-.5.5h-11a.5.5 0 0 1-.5-.5v-11a.5.5 0 0 1 .5-.5H9a.5.5 0 0 0 0-1H2.5A1.5 1.5 0 0 0 1 2.5z"/>', 14);
$envelope = $icon('<path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v.217l7 4.2 7-4.2V4a1 1 0 0 0-1-1zm13 2.383-4.708 2.825L15 11.105zm-.034 6.876-5.64-3.471L8 9.583l-1.326-.795-5.64 3.47A1 1 0 0 0 2 13h12a1 1 0 0 0 .966-.741M1 11.105l4.708-2.897L1 5.383z"/>', 40);

$strings = [
    'empty'     => Text::_('PLG_KUNENA_INBOX_EMPTY'),
    'loading'   => Text::_('PLG_KUNENA_INBOX_LOADING'),
    'error'     => Text::_('PLG_KUNENA_INBOX_ERROR'),
    'unblock'   => Text::_('PLG_KUNENA_INBOX_UNBLOCK'),
    'blockUser' => Text::_('PLG_KUNENA_INBOX_BLOCK_USER'),
    'none'      => Text::_('PLG_KUNENA_INBOX_BLOCKED_NONE'),
    'select'    => Text::_('PLG_KUNENA_INBOX_SELECT'),
    'selected'  => Text::_('PLG_KUNENA_INBOX_SELECTED'),
    'older'     => Text::_('PLG_KUNENA_INBOX_OLDER'),
    'toName'    => Text::_('PLG_KUNENA_INBOX_TO_NAME'),
    'replyTo'   => Text::_('PLG_KUNENA_INBOX_REPLY_TO'),
    'send'      => Text::_('PLG_KUNENA_INBOX_SEND'),
    'sendKeys'  => Text::_('PLG_KUNENA_INBOX_SEND_KEYS'),
    'back'      => Text::_('PLG_KUNENA_INBOX_BACK'),
    'attachTo'  => Text::_('PLG_KUNENA_INBOX_ATTACH'),
    'note'      => Text::_('PLG_KUNENA_INBOX_NOTIFICATION'),
    'icons'     => $icons,
];
$e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<div class="kinbox" id="kinbox" data-ajax="<?php echo $e($ajax); ?>"
     data-token="<?php echo $e($token); ?>"
     data-to="<?php echo $e((string) $toName); ?>"
     data-toid="<?php echo (int) $toId; ?>"
     data-openid="<?php echo (int) $openId; ?>"
     data-usersearch="<?php echo $e($userSearch); ?>"
     data-messages="<?php echo $messages ? 1 : 0; ?>"
     data-attach="<?php echo $attachments ? 1 : 0; ?>"
     data-strings="<?php echo $e(json_encode($strings)); ?>">
    <div class="kinbox-bar">
        <div class="kinbox-filters" role="group" aria-label="<?php echo $e(Text::_('PLG_KUNENA_INBOX_TAB')); ?>">
            <button type="button" class="active" aria-pressed="true" data-filter="all"><?php echo Text::_('PLG_KUNENA_INBOX_ALL'); ?></button>
            <?php if ($messages) : ?>
                <button type="button" aria-pressed="false" data-filter="message"><?php echo Text::_('PLG_KUNENA_INBOX_MESSAGES'); ?></button>
            <?php endif; ?>
            <?php if ($notifications) : ?>
                <button type="button" aria-pressed="false" data-filter="notification"><?php echo Text::_('PLG_KUNENA_INBOX_NOTIFICATIONS_TAB'); ?></button>
            <?php endif; ?>
            <?php if ($messages) : ?>
                <button type="button" aria-pressed="false" data-filter="sent"><?php echo Text::_('PLG_KUNENA_INBOX_SENT'); ?></button>
            <?php endif; ?>
        </div>
        <?php if ($messages) : ?>
            <button type="button" class="btn btn-primary btn-sm kinbox-new" data-action="compose"><?php echo $pencil . ' ' . Text::_('PLG_KUNENA_INBOX_NEW_MESSAGE'); ?></button>
        <?php endif; ?>
    </div>

    <div class="alert alert-info d-none" data-role="notice" role="status"></div>

    <div class="kinbox-panes" data-role="panes" data-view="list">
        <section class="kinbox-listpane" data-role="listpane" aria-label="<?php echo $e(Text::_('PLG_KUNENA_INBOX_TAB')); ?>">
            <div class="kinbox-selectbar">
                <input class="form-check-input" type="checkbox" data-role="selectall" aria-label="<?php echo $e(Text::_('PLG_KUNENA_INBOX_SELECT_ALL')); ?>"/>
                <span data-role="selcount"></span>
                <div class="kinbox-tools">
                    <button type="button" class="kinbox-link" data-action="markall"><?php echo Text::_('PLG_KUNENA_INBOX_MARK_ALL_READ'); ?></button>
                    <button type="button" class="kinbox-link is-danger" data-action="delete" disabled><?php echo Text::_('PLG_KUNENA_INBOX_DELETE_SELECTED'); ?></button>
                </div>
            </div>
            <div class="kinbox-list">
                <div data-role="list"></div>
                <div data-role="more" class="kinbox-more d-none"></div>
            </div>
        </section>

        <section class="kinbox-readpane">
            <div data-role="placeholder" class="kinbox-placeholder kinbox-empty">
                <?php echo $envelope; ?>
                <p class="m-0"><?php echo Text::_('PLG_KUNENA_INBOX_PICK'); ?></p>
            </div>

            <div data-role="compose" class="kinbox-compose d-none">
                <div class="kinbox-head">
                    <button type="button" class="kinbox-back" data-action="cancel" aria-label="<?php echo $e(Text::_('PLG_KUNENA_INBOX_BACK')); ?>"><?php echo $icons['back']; ?></button>
                    <div class="kinbox-head-text"><h3 class="kinbox-title"><?php echo Text::_('PLG_KUNENA_INBOX_NEW_MESSAGE'); ?></h3></div>
                </div>
                <div class="kinbox-form">
                    <div>
                        <label class="form-label" for="kinbox-to"><?php echo Text::_('PLG_KUNENA_INBOX_TO'); ?></label>
                        <input type="text" class="form-control" id="kinbox-to" maxlength="150" autocomplete="off"/>
                    </div>
                    <div>
                        <label class="form-label" for="kinbox-subject"><?php echo Text::_('PLG_KUNENA_INBOX_SUBJECT'); ?></label>
                        <input type="text" class="form-control" id="kinbox-subject" maxlength="150"/>
                    </div>
                    <div>
                        <label class="form-label" for="kinbox-body"><?php echo Text::_('PLG_KUNENA_INBOX_MESSAGE'); ?></label>
                        <textarea class="form-control" id="kinbox-body" rows="6" maxlength="10000"></textarea>
                    </div>
                    <?php if ($attachments) : ?>
                        <div>
                            <label class="form-label" for="kinbox-files"><?php echo Text::_('PLG_KUNENA_INBOX_ATTACH'); ?></label>
                            <input type="file" class="form-control" id="kinbox-files" multiple/>
                        </div>
                    <?php endif; ?>
                    <div class="kinbox-actions">
                        <button type="button" class="btn btn-primary kinbox-send" data-action="send"><?php echo $icons['send'] . ' ' . Text::_('PLG_KUNENA_INBOX_SEND'); ?></button>
                        <button type="button" class="btn btn-link text-decoration-none" data-action="cancel"><?php echo Text::_('PLG_KUNENA_INBOX_CANCEL'); ?></button>
                        <small><?php echo Text::_('PLG_KUNENA_INBOX_SEND_KEYS'); ?></small>
                    </div>
                </div>
            </div>

            <div data-role="thread" class="kinbox-thread d-none"></div>
        </section>
    </div>

    <details class="kinbox-settings" data-role="blockbox">
        <summary><?php echo Text::_('PLG_KUNENA_INBOX_SETTINGS'); ?></summary>
        <div class="kinbox-settings-body">
            <div class="form-check m-0">
                <input class="form-check-input" type="checkbox" id="kinbox-email" <?php echo $emailOn ? 'checked' : ''; ?>/>
                <label class="form-check-label" for="kinbox-email"><?php echo Text::_('PLG_KUNENA_INBOX_EMAIL_ALSO'); ?></label>
            </div>
            <div>
                <strong><?php echo Text::_('PLG_KUNENA_INBOX_BLOCKED'); ?></strong>
                <p class="text-body-secondary mt-1 mb-2"><?php echo Text::_('PLG_KUNENA_INBOX_BLOCKED_HELP'); ?></p>
                <div data-role="blocklist" class="kinbox-blocked mb-2"></div>
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control" id="kinbox-block-name" maxlength="150" aria-label="<?php echo $e(Text::_('PLG_KUNENA_INBOX_BLOCKED')); ?>" placeholder="<?php echo $e(Text::_('PLG_KUNENA_INBOX_TO')); ?>"/>
                    <button type="button" class="btn btn-outline-danger" data-action="blockname"><?php echo Text::_('PLG_KUNENA_INBOX_BLOCK'); ?></button>
                </div>
            </div>
        </div>
    </details>
</div>
<script<?php echo KunenaNonce::attribute(); ?>>
(function () {
    var root = document.getElementById('kinbox');

    if (!root || root.dataset.ready) {
        return;
    }

    root.dataset.ready = '1';

    var S = JSON.parse(root.dataset.strings);
    var I = S.icons;
    var el = function (role) { return root.querySelector('[data-role="' + role + '"]'); };
    var panes = el('panes');
    var lang = document.documentElement.lang || undefined;
    var state = {filter: 'all', start: 0, selected: {}, reply: 0, open: 0, opening: 0, thread: 0, drafts: {}, sending: {}};

    // The text is also put in attributes (the link of a message, data-url): the quotes are escaped too, or a quote in the text ends the
    // attribute and what follows is an attribute of the attacker.
    function esc(text) {
        return String(text == null ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // An attribute with an address. The name and its "=" are two strings: the SEF plugin of Joomla rewrites every href="..." and
    // src="..." in the page, also in a string of this script, and the address would get the path of the site in front of it.
    function attr(name, value) {
        return ' ' + name + '="' + esc(value) + '"';
    }

    function html(text) {
        return esc(text).replace(/(https?:\/\/[^\s<]+)/g, function (url) {
            // The signs after an address belong to the sentence (a full stop, a quote, a bracket which was opened before it): the link
            // opened an address with them. The text is escaped already, a quote is &quot; here.
            var end = '';
            var sign;

            while ((sign = /(?:&quot;|&#39;|&gt;|&lt;|[.,;:!?)\]])$/.exec(url))) {
                if ((sign[0] === ')' && url.split('(').length >= url.split(')').length) || (sign[0] === ';' && /&\w+;$/.test(url))) {
                    break;
                }

                url = url.slice(0, -sign[0].length);
                end = sign[0] + end;
            }

            return '<a rel="nofollow noopener" target="_blank" href' + '="' + url + '">' + url + '</a>' + end;
        }).replace(/\n/g, '<br>');
    }

    function format(text, value) {
        // A function: "$" is a sign of its own in a text, and a name can have it.
        return String(text).replace(/%[sd]/, () => value);
    }

    // The moments in the language and the time zone of the reader: the hour today, the day of the week this week, else the date.
    function dayKey(date) {
        return date.getFullYear() + '-' + date.getMonth() + '-' + date.getDate();
    }

    function daysAgo(date) {
        var today = new Date();
        today.setHours(0, 0, 0, 0);
        var day = new Date(date.getTime());
        day.setHours(0, 0, 0, 0);

        return Math.round((today - day) / 86400000);
    }

    function intl(date, options) {
        try {
            return new Intl.DateTimeFormat(lang, options).format(date);
        } catch (error) {
            return date.toLocaleString();
        }
    }

    function when(item) {
        var date = item.stamp ? new Date(item.stamp) : null;

        if (!date || isNaN(date)) {
            return '<time>' + esc(item.time) + '</time>';
        }

        var ago = daysAgo(date);
        var text = ago === 0 ? intl(date, {hour: '2-digit', minute: '2-digit'})
            : ago < 7 ? intl(date, {weekday: 'short'})
                : date.getFullYear() === new Date().getFullYear() ? intl(date, {day: 'numeric', month: 'short'})
                    : intl(date, {day: 'numeric', month: 'short', year: 'numeric'});

        return '<time datetime="' + esc(item.stamp) + '" title="' + esc(item.time) + '">' + esc(text) + '</time>';
    }

    function dayLabel(date) {
        var ago = daysAgo(date);
        var text;

        if (ago < 2) {
            try {
                text = new Intl.RelativeTimeFormat(lang, {numeric: 'auto'}).format(-ago, 'day');
            } catch (error) {
                text = '';
            }
        }

        text = text || intl(date, {weekday: 'long', day: 'numeric', month: 'long', year: date.getFullYear() === new Date().getFullYear() ? undefined : 'numeric'});

        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    function avatar(name, url, small, kind) {
        var letter = String(name || '?').trim().charAt(0).toUpperCase() || '?';

        return '<span class="kinbox-avatar' + (small ? ' is-small' : '') + '" aria-hidden="true">'
            + (url ? '<img alt="" loading="lazy"' + attr('src', url) + '>' : esc(letter))
            + (kind ? '<span class="kinbox-kind">' + I.bell + '</span>' : '') + '</span>';
    }

    function call(task, data, post) {
        var params = data instanceof FormData ? data : new URLSearchParams(data || {});
        params.set('task', task);
        var url = root.dataset.ajax;
        var options = {credentials: 'same-origin', headers: {'Accept': 'application/json'}};

        if (post) {
            params.set(root.dataset.token, '1');
            options.method = 'POST';
            options.body = params;
        } else {
            url += '&' + params.toString();
        }

        return fetch(url, options).then(function (response) { return response.json(); }).then(function (json) {
            if (!json.success) {
                throw new Error(json.message || S.error);
            }

            // com_ajax gives the result of every plugin which answers: the one of this plugin is the first.
            return Array.isArray(json.data) ? json.data[0] : json.data;
        });
    }

    function notice(text, type) {
        var box = el('notice');
        box.className = 'alert alert-' + (type || 'info');
        box.textContent = text;

        if (!text) {
            box.classList.add('d-none');
        }
    }

    function fail(error) {
        notice(error.message, 'danger');
    }

    function badge(unread) {
        var tab = document.querySelector('[data-bs-target="#inbox"], a[href="#inbox"], button[aria-controls="inbox"]');

        if (tab) {
            tab.textContent = tab.textContent.replace(/\s*\(\d+\)\s*$/, '') + (unread ? ' (' + unread + ')' : '');
        }

        // The live notices write the number in the menu and the title of the page.
        document.dispatchEvent(new CustomEvent('kunena-inbox:unread', {detail: {unread: unread}}));
    }

    // The reading pane shows one of: the invitation to choose, a conversation, the new message. On a narrow inbox the list and the
    // reading pane take turns ("list" shows the list).
    function show(view) {
        var pane = view === 'list' ? 'placeholder' : view;

        panes.dataset.view = view;

        // A conversation which is still loading does not come over the new message or the list.
        if (view !== 'thread') {
            state.opening += 1;
        }

        ['placeholder', 'compose', 'thread'].forEach(function (role) {
            var box = el(role);
            box.classList.toggle('d-none', role !== pane);
            box.classList.remove('kinbox-enter');
        });

        if (view !== 'list') {
            void el(pane).offsetWidth;
            el(pane).classList.add('kinbox-enter');

            // One pane at a time: the top of the inbox comes into view.
            if (!el('listpane').offsetParent && root.getBoundingClientRect().top < 0) {
                root.scrollIntoView({block: 'start'});
            }
        } else {
            state.open = 0;
            markActive();
        }
    }

    function markActive() {
        root.querySelectorAll('.kinbox-row').forEach(function (row) {
            row.classList.toggle('is-active', String(row.dataset.id) === String(state.open));
        });
    }

    function updateSelection() {
        var ids = Object.keys(state.selected).filter(function (id) { return state.selected[id]; });
        var boxes = root.querySelectorAll('[data-select]');
        var all = el('selectall');

        el('selcount').textContent = ids.length ? format(S.selected, ids.length) : '';
        root.querySelector('[data-action="delete"]').disabled = !ids.length;
        all.checked = boxes.length > 0 && ids.length === boxes.length;
        all.indeterminate = ids.length > 0 && ids.length < boxes.length;

        return ids;
    }

    function renderBlocked(list) {
        el('blocklist').innerHTML = list.length ? list.map(function (user) {
            return '<div>' + esc(user.name)
                + ' <button type="button" class="btn btn-outline-secondary btn-sm py-0" data-unblock="' + user.id + '">' + esc(S.unblock) + '</button></div>';
        }).join('') : '<div class="text-body-secondary">' + esc(S.none) + '</div>';
    }

    // done: what follows a block which was made. A refused one leaves the name in its field.
    function blockCall(task, data, done) {
        return call(task, data, true).then(function (result) {
            renderBlocked(result.blocked);
            notice('');

            if (done) {
                done();
            }
        }).catch(fail);
    }

    function row(item) {
        var note = item.type !== 'message';
        var clip = item.files && item.files.length ? '<span class="kinbox-clip">' + I.attach + item.files.length + '</span>' : '';
        var who, pic, lines;

        if (note) {
            // A notification: its topic, then what happened in it.
            who = item.subject || S.note;
            pic = avatar(item.from, item.avatar, false, true);
            lines = '<span class="kinbox-subject">' + esc(item.text) + '</span>'
                + (item.report ? '<span class="kinbox-excerpt kinbox-report">' + esc(item.report) + '</span>' : '');
        } else {
            who = item.mine ? format(S.toName, item.to) : item.from;
            pic = item.mine ? avatar(item.to, item.to_avatar) : avatar(item.from, item.avatar);
            lines = '<span class="kinbox-subject">' + esc(item.subject) + clip + '</span><span class="kinbox-excerpt">' + esc(item.text) + '</span>';
        }

        return '<li class="kinbox-row' + (item.read ? '' : ' is-unread') + (note ? ' is-notification' : '')
            + (String(item.id) === String(state.open) ? ' is-active' : '') + '" data-id="' + item.id + '">'
            + '<input class="form-check-input" type="checkbox" data-select="' + item.id + '" aria-label="' + esc(S.select) + '"' + (state.selected[item.id] ? ' checked' : '') + '>'
            + '<button type="button" class="kinbox-open" data-open="' + item.id + '"' + attr('data-url', item.url) + ' data-type="' + esc(item.type) + '">'
            + pic + '<span class="kinbox-row-main"><span class="kinbox-row-top"><span class="kinbox-who">' + esc(who) + '</span>' + when(item) + '</span>'
            + lines + '</span></button></li>';
    }

    function load(append) {
        if (!append) {
            state.start = 0;
            state.selected = {};
            el('list').innerHTML = '<div class="kinbox-empty">' + esc(S.loading) + '</div>';
        }

        // The answer of the last request only: two clicks on "Older" showed the same entries twice and left out the next ones, and a late
        // answer of another filter took the place of the list.
        var request = state.request = (state.request || 0) + 1;

        call('list', {filter: state.filter, start: state.start}).then(function (data) {
            if (request !== state.request) {
                return;
            }

            var list = el('list');
            // A message which came in the meantime moved the others one place: the last one of the list was shown again.
            var rows = data.items.filter(function (item) {
                return !append || !list.querySelector('.kinbox-row[data-id="' + Number(item.id) + '"]');
            }).map(row).join('');

            if (!append) {
                list.innerHTML = rows ? '<ul class="kinbox-rows">' + rows + '</ul>' : '<div class="kinbox-empty">' + esc(S.empty) + '</div>';
            } else {
                list.querySelector('.kinbox-rows').insertAdjacentHTML('beforeend', rows);
            }

            state.start += data.items.length;
            el('more').innerHTML = state.start < data.total ? '<button type="button" class="btn btn-outline-secondary btn-sm" data-action="more">' + esc(S.older) + '</button>' : '';
            el('more').classList.toggle('d-none', state.start >= data.total);
            updateSelection();
            badge(data.unread);
        }).catch(fail);
    }

    function message(m, next, previous) {
        var date = new Date(m.stamp);
        var valid = m.stamp && !isNaN(date);
        var day = valid && (!previous || !previous.stamp || dayKey(new Date(previous.stamp)) !== dayKey(date))
            ? '<div class="kinbox-day">' + esc(dayLabel(date)) + '</div>' : '';
        // The last of the messages which one user wrote in a row (the same day) carries his picture.
        var last = !next || next.from_id !== m.from_id || (valid && next.stamp && dayKey(new Date(next.stamp)) !== dayKey(date));
        var files = m.files && m.files.length ? '<div class="kinbox-files">' + m.files.map(function (f) {
            return '<a class="kinbox-file"' + attr('href', f.url) + '>' + I.attach + '<span>' + esc(f.name) + '</span><small>' + esc(f.size) + '</small></a>';
        }).join('') + '</div>' : '';

        return day + '<div class="kinbox-msg' + (m.mine ? ' is-mine' : '') + (last ? ' is-last' : '') + '">'
            + avatar(m.from, m.avatar, true)
            + '<div class="kinbox-bubble"><div>' + html(m.text) + '</div>' + files
            + '<span class="kinbox-meta"><time' + (valid ? ' datetime="' + esc(m.stamp) + '"' : '') + ' title="' + esc(m.time) + '">'
            + esc(valid ? intl(date, {hour: '2-digit', minute: '2-digit'}) : m.time) + '</time></span></div></div>';
    }

    function openItem(id, type, url) {
        // The answer of the last click only: a late one replaced the conversation which was opened after it, with the text typed in it.
        var opening = state.opening += 1;

        call('view', {id: id}).then(function (data) {
            badge(data.unread);

            if (opening !== state.opening) {
                return;
            }

            // An entry opened by its number only (the link of a live notice): its kind and its link are those of the answer.
            type = type || data.items[0].type;
            url = url || data.items[0].url;

            // All the messages of a conversation are read when it is opened: the others stayed bold.
            data.items.forEach(function (item) {
                var listed = root.querySelector('.kinbox-row[data-id="' + Number(item.id) + '"]');

                if (listed) {
                    listed.classList.remove('is-unread');
                }
            });

            if (type !== 'message') {
                if (url) {
                    window.location.href = url;
                }

                return;
            }

            var box = el('thread');
            var first = data.items[0];
            var last = data.items[data.items.length - 1];
            var other = data.items.filter(function (m) { return !m.mine; })[0];
            var otherId = other ? other.from_id : first.to_id;
            var otherName = other ? other.from : first.to;
            var otherAvatar = other ? other.avatar : first.to_avatar;
            var attach = root.dataset.attach === '1';
            var canSend = root.dataset.messages === '1';

            // The answer which is not sent yet comes back with its conversation: it was gone when another one was opened.
            var typed = el('replybody');

            if (typed && state.thread) {
                state.drafts[state.thread] = typed.value;
            }

            state.thread = first.id;
            state.reply = last.id;
            state.open = id;
            box.innerHTML = '<div class="kinbox-head">'
                + '<button type="button" class="kinbox-back" data-action="back" aria-label="' + esc(S.back) + '">' + I.back + '</button>'
                + avatar(otherName, otherAvatar)
                + '<div class="kinbox-head-text"><h3 class="kinbox-title">' + esc(first.subject) + '</h3><div class="kinbox-with">' + esc(otherName) + '</div></div>'
                + (otherId > 0 ? '<button type="button" class="kinbox-link is-danger" data-action="blockuser" data-uid="' + Number(otherId) + '">' + esc(format(S.blockUser, otherName)) + '</button>' : '')
                + '</div>'
                + '<div class="kinbox-messages" role="log" data-role="messages">'
                + data.items.map(function (m, index) { return message(m, data.items[index + 1], data.items[index - 1]); }).join('')
                + '</div>'
                // Nobody is there to answer when the account of the other user was deleted, and no answer is sent when the private messages were switched off.
                + (otherId > 0 && canSend ? '<div class="kinbox-replybox">'
                + '<textarea class="form-control" rows="1" maxlength="10000" data-role="replybody" placeholder="' + esc(format(S.replyTo, otherName)) + '" aria-label="' + esc(format(S.replyTo, otherName)) + '"></textarea>'
                + '<div class="kinbox-replyactions">'
                + (attach ? '<label class="kinbox-icon m-0" for="kinbox-replyfiles" title="' + esc(S.attachTo) + '">' + I.clip + '<span class="visually-hidden">' + esc(S.attachTo) + '</span></label>'
                    + '<input type="file" class="visually-hidden" id="kinbox-replyfiles" multiple data-role="replyfiles">' : '')
                + '<button type="button" class="btn btn-primary kinbox-send" data-action="reply">' + I.send + ' ' + esc(S.send) + '</button>'
                + '</div>'
                + '<div class="kinbox-replynote"><span class="kinbox-pickedfiles" data-role="picked"></span></div>'
                + '</div>' : '');

            if (el('replybody')) {
                el('replybody').value = state.drafts[first.id] || '';
            }

            show('thread');
            markActive();

            var messages = el('messages');
            messages.scrollTop = messages.scrollHeight;

            // On a phone the page scrolls, not the messages: it stayed at the oldest message, also after an answer.
            var list = el('listpane');

            if (list && list.offsetParent === null) {
                (el('replybody') || messages).scrollIntoView({block: 'nearest'});
            }
        }).catch(fail);
    }

    // The user of the link of a profile: his number, as long as the field shows the name which was filled in.
    function recipientId() {
        return root.dataset.toid && document.getElementById('kinbox-to').value === root.dataset.to ? root.dataset.toid : 0;
    }

    function send(data, fileInput, button) {
        // Ctrl+Enter does not look at the button: pressed twice, or held, it sent the message twice.
        if (button && button.disabled) {
            return Promise.resolve(false);
        }

        var form = new FormData();

        Object.keys(data).forEach(function (key) { form.append(key, data[key]); });

        if (fileInput && fileInput.files) {
            Array.prototype.forEach.call(fileInput.files, function (file) { form.append('files[]', file); });
        }

        if (button) {
            button.disabled = true;
        }

        return call('send', form, true).then(function (result) {
            // Only the answer to a sent message has this text: the message stays in the form without it.
            if (!result || !result.message) {
                throw new Error(S.error);
            }

            notice(result.message, 'success');
            return true;
        }).catch(function (error) { fail(error); return false; }).then(function (ok) {
            if (button) {
                button.disabled = false;
            }

            return ok;
        });
    }

    function setFilter(filter) {
        state.filter = filter;
        root.querySelectorAll('[data-filter]').forEach(function (button) {
            var on = button.dataset.filter === filter;
            button.classList.toggle('active', on);
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    function sendNew(button) {
        // What is typed while the message is on its way is the next one: it was emptied with the sent one.
        var ids = ['kinbox-subject', 'kinbox-body', 'kinbox-files'];
        var sent = ids.map(function (id) { return (document.getElementById(id) || {}).value; });

        send({to: document.getElementById('kinbox-to').value, toid: recipientId(), subject: document.getElementById('kinbox-subject').value, body: document.getElementById('kinbox-body').value}, document.getElementById('kinbox-files'), button).then(function (ok) {
            if (ok) {
                // Only here: an answer emptied the new message which was not sent yet.
                ids.forEach(function (id, index) {
                    var input = document.getElementById(id);

                    // No field for files when the attachments of the inbox are off.
                    if (input && input.value === sent[index]) {
                        input.value = '';
                    }
                });
                show('list');
                setFilter('sent');
                load(false);
            }
        });
    }

    function sendReply(button) {
        var thread = state.thread;
        var text = el('replybody').value;

        // The conversation which is opened again while its answer is on its way has a new button, and the text: it was sent twice.
        if (state.sending[thread]) {
            return;
        }

        state.sending[thread] = true;
        send({reply: state.reply, body: text, subject: ''}, el('replyfiles'), button).then(function (ok) {
            delete state.sending[thread];

            if (ok) {
                notice('');

                // What was typed after it while it was on its way stays.
                if (state.drafts[thread] === text) {
                    delete state.drafts[thread];
                }

                // The text is sent: it stayed, to be sent again, until the conversation was loaded. Not the one of another conversation, which
                // was opened while it was sent.
                if (state.thread === thread) {
                    if (el('replybody').value === text) {
                        el('replybody').value = '';
                    }

                    if (panes.dataset.view === 'thread') {
                        openItem(state.reply, 'message', '');
                    }
                }

                load(false);
            }
        });
    }

    root.addEventListener('click', function (event) {
        var target = event.target.closest('[data-filter],[data-action],[data-open],[data-unblock]');

        if (!target || target.disabled) {
            return;
        }

        event.preventDefault();

        if (target.dataset.filter) {
            setFilter(target.dataset.filter);
            notice('');
            show('list');
            load(false);
        } else if (target.dataset.unblock) {
            blockCall('unblock', {id: target.dataset.unblock});
        } else if (target.dataset.open) {
            notice('');
            openItem(target.dataset.open, target.dataset.type, target.dataset.url);
        } else {
            switch (target.dataset.action) {
                case 'compose':
                    notice('');
                    show('compose');
                    document.getElementById('kinbox-' + (document.getElementById('kinbox-to').value ? 'subject' : 'to')).focus();
                    break;
                case 'cancel':
                case 'back':
                    show('list');
                    break;
                case 'send':
                    sendNew(target);
                    break;
                case 'reply':
                    sendReply(target);
                    break;
                case 'blockuser':
                    blockCall('block', {id: target.dataset.uid}, function () { el('blockbox').open = true; });
                    break;
                case 'blockname':
                    blockCall('block', {to: document.getElementById('kinbox-block-name').value}, function () { document.getElementById('kinbox-block-name').value = ''; });
                    break;
                case 'more':
                    load(true);
                    break;
                case 'markall':
                    call('read', {}, true).then(function (data) { badge(data.unread); load(false); }).catch(fail);
                    break;
                case 'delete':
                    var ids = updateSelection();

                    if (ids.length) {
                        var params = {};
                        ids.forEach(function (id, index) { params['ids[' + index + ']'] = id; });
                        call('delete', params, true).then(function (data) {
                            if (ids.indexOf(String(state.open)) !== -1) {
                                show('list');
                            }

                            badge(data.unread);
                            load(false);
                        }).catch(fail);
                    }

                    break;
            }
        }
    });

    root.addEventListener('change', function (event) {
        var target = event.target;

        if (target.dataset.select) {
            state.selected[target.dataset.select] = target.checked;
            updateSelection();
        } else if (target.dataset.role === 'selectall') {
            root.querySelectorAll('[data-select]').forEach(function (box) {
                box.checked = target.checked;
                state.selected[box.dataset.select] = target.checked;
            });
            updateSelection();
        } else if (target.dataset.role === 'replyfiles') {
            el('picked').textContent = Array.prototype.map.call(target.files, function (file) { return file.name; }).join(', ');
        } else if (target.id === 'kinbox-email') {
            // One at a time: after two quick clicks the refusal of the first one turned the saved second one.
            target.disabled = true;
            call('setmail', {value: target.checked ? 1 : 0}, true).catch(function (error) {
                // Not saved: the box showed a choice which the server does not have.
                target.checked = !target.checked;
                fail(error);
            }).finally(function () {
                target.disabled = false;
            });
        }
    });

    // The answer grows with its text; Ctrl+Enter (Cmd+Enter) sends the answer or the new message.
    root.addEventListener('input', function (event) {
        if (event.target.dataset.role === 'replybody') {
            event.target.style.height = 'auto';
            event.target.style.height = event.target.scrollHeight + 2 + 'px';
        }
    });

    root.addEventListener('keydown', function (event) {
        var target = event.target;

        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            if (target.dataset.role === 'replybody') {
                event.preventDefault();
                sendReply(root.querySelector('[data-action="reply"]'));
            } else if (target.id === 'kinbox-body') {
                event.preventDefault();
                sendNew(root.querySelector('[data-action="send"]'));
            }
        } else if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && target.classList.contains('kinbox-open')) {
            // The arrows go from entry to entry in the list.
            var all = Array.prototype.slice.call(root.querySelectorAll('.kinbox-open'));
            var next = all[all.indexOf(target) + (event.key === 'ArrowDown' ? 1 : -1)];

            if (next) {
                event.preventDefault();
                next.focus();
            }
        }
    });

    el('blockbox').addEventListener('toggle', function () {
        if (this.open) {
            call('blocked').then(function (result) { renderBlocked(result.blocked); }).catch(fail);
        }
    });

    // A live notice of another page tells of a new entry: the list shows it.
    document.addEventListener('kunena-inbox:new', function () {
        // Not while messages are ticked: the new list took the ticks away.
        if (state.start <= 20 && !Object.values(state.selected).some(Boolean)) {
            load(false);
        }
    });

    // The names of the users under the fields of a recipient and of a user to block, while a name is typed. The script of the names
    // is deferred: it runs before DOMContentLoaded.
    function attachNames() {
        if (!window.KunenaUserAutocomplete || !root.dataset.usersearch) {
            return;
        }

        ['kinbox-to', 'kinbox-block-name'].forEach(function (id) {
            window.KunenaUserAutocomplete.attach(document.getElementById(id), {url: root.dataset.usersearch});
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', attachNames);
    } else {
        attachNames();
    }

    if (root.dataset.to) {
        document.getElementById('kinbox-to').value = root.dataset.to;
        show('compose');
    }

    if (root.dataset.openid > 0) {
        openItem(root.dataset.openid, '', '');
    }

    load(false);
}());
</script>
