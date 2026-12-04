// The end of a ban in the form of a profile is a time of the moderator, as it is shown to him in the list of the bans: it was read as
// UTC, so the ban of a moderator west of UTC ended hours early (or at once), and the form showed another time than the list.
describe('Kunena bans: the end is a time of the moderator', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const moderator = 798;
  const ids = {};
  const old = {};

  const message = (parent) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (${parent}, ${ids.topic}, 3, 'CI Author', ${ids.user}, '', 'Cypress ban ${stamp}', UNIX_TIMESTAMP(), '127.0.0.1', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
  ).then((row) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${row.insertId}, 'Text ${stamp}')`).then(() => row.insertId));

  // The ban form of the profile of the user, sent by the moderator who is logged in.
  const ban = (fields) => cy.request(`${base}&view=home`).then((page) => cy.request({
    method: 'POST',
    url: `${base}&view=user`,
    form: true,
    body: { task: 'ban', userid: ids.user, banlevel: 0, expiration: '', reason_public: '', reason_private: '', comment: '', ...fields, [/name="([0-9a-f]{32})" value="1"/.exec(page.body)[1]]: 1 },
    failOnStatusCode: false,
    followRedirect: false,
  })).then((response) => expect(response.status, 'the status').to.be.lessThan(400));

  const bans = () => cy.task('queryDB', `SELECT CAST(expiration AS CHAR) AS expiration FROM #__kunena_users_banned WHERE userid = ${ids.user}`).then((rows) => rows.map((row) => row.expiration));

  beforeEach(() => {
    // A user of the forum with one topic of two messages, and ci-user as a global moderator.
    cy.task(
      'queryDB',
      `INSERT INTO #__users (name, username, email, password, block, sendEmail, registerDate, lastvisitDate, activation, params, lastResetTime, resetCount, otpKey, otep, requireReset, authProvider) VALUES ('CI Author', 'ci-ban-${stamp}', 'ci-ban-${stamp}@example.com', 'x', 0, 0, NOW(), NULL, '', '{}', NULL, 0, '', '', 0, '')`,
    ).then((user) => {
      ids.user = user.insertId;
      cy.task('queryDB', `INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (${ids.user}, 2)`);
      cy.task('queryDB', `INSERT INTO #__kunena_users (userid, posts, signature) VALUES (${ids.user}, 2, 'Signature ${stamp}')`);

      return cy.task(
        'queryDB',
        `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress ban ${stamp}', 0, 0, 0, 0, 0, 2, 0, 0, 0, 0, 0, UNIX_TIMESTAMP(), ${ids.user}, 'x', '', 0, UNIX_TIMESTAMP(), ${ids.user}, 'x', '', 0, '')`,
      );
    }).then((topic) => {
      ids.topic = topic.insertId;

      return message(0);
    }).then((first) => {
      ids.first = first;

      return message(first);
    }).then((reply) => {
      ids.reply = reply;
      cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${ids.first}, last_post_id = ${ids.reply} WHERE id = ${ids.topic}`);
    });
    cy.task('queryDB', `INSERT INTO #__kunena_user_categories (user_id, category_id, role, allreadtime, subscribed, params) VALUES (${moderator}, 0, 1, UNIX_TIMESTAMP(), 0, '') ON DUPLICATE KEY UPDATE role = 1`);
    cy.task('queryDB', `UPDATE #__kunena_users SET moderator = 1 WHERE userid = ${moderator}`);
  });

  afterEach(() => {
    Object.entries(old).forEach(([name, value]) => cy.kunena_setOption(name, value));
    Object.keys(old).forEach((name) => delete old[name]);
    cy.task('queryDB', `UPDATE #__kunena_users SET moderator = 0 WHERE userid = ${moderator}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_categories WHERE user_id = ${moderator} AND category_id = 0`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid IN (${ids.first}, ${ids.reply})`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_users_banned WHERE userid = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__kunena_logs WHERE target_user = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__kunena_users WHERE userid = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__user_usergroup_map WHERE user_id = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__users WHERE id = ${ids.user}`);
    cy.kunena_fixUserCounters();
    cy.task('queryDB', "UPDATE #__kunena_categories c SET numTopics = (SELECT COUNT(*) FROM #__kunena_topics t WHERE t.category_id = c.id AND t.hold = 0 AND t.moved_id = 0), numPosts = (SELECT COALESCE(SUM(t.posts), 0) FROM #__kunena_topics t WHERE t.category_id = c.id AND t.hold = 0 AND t.moved_id = 0) WHERE c.id = 3");
  });

  let params;

  beforeEach(() => {
    cy.task('queryDB', `SELECT params FROM #__users WHERE id = ${moderator}`).then((rows) => {
      params = rows[0].params;
      cy.task('queryDB', `UPDATE #__users SET params = '${JSON.stringify({ ...JSON.parse(params || '{}'), timezone: 'Pacific/Honolulu' })}' WHERE id = ${moderator}`);
    });
  });

  afterEach(() => {
    cy.then(() => cy.task('queryDB', `UPDATE #__users SET params = '${String(params).replace(/'/g, "\\'")}' WHERE id = ${moderator}`));
  });

  // The end in the ban form of the profile.
  const shown = () => cy.request(`${base}&view=user&userid=${ids.user}`).then((page) => /id="ban-expiration"[^>]*?value="([^"]*)"/s.exec(page.body)?.[1]);

  it('keeps the time the moderator typed, and shows it again', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    ban({ expiration: '2030-10-23 10:00:00' });
    bans().should('deep.equal', ['2030-10-23 20:00:00']);
    shown().should('equal', '2030-10-23 10:00:00');
  });

  it('keeps a ban for life for life', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    ban({});
    bans().should('deep.equal', ['9999-12-31 23:59:59']);
    shown().then((expiration) => ban({ expiration, reason_public: 'again' }));
    bans().should('deep.equal', ['9999-12-31 23:59:59']);
  });
});
