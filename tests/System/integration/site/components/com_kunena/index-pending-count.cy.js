// The index tells a moderator how many posts of a category wait for his approval, with a link to them. A scheduled reply (it waits for
// its time, not for a moderator) was counted and is not in the list; a post which waits for more than a month was counted, and the
// list of the link has the posts of the last month only. A reply which waited when its topic was deleted was counted too. The number and the list agree now.
describe('Kunena index: the number of the waiting posts', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Cypress pending ${stamp}`;

  const addTopic = (name, text, values = {}) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (${values.catid ?? 3}, '${subject} ${name}', 0, 0, 0, ${values.hold ?? 0}, 0, 1, 0, 0, 0, 0, 0, UNIX_TIMESTAMP() - 3600, ${values.userid ?? 798}, '${text}', '', 0, UNIX_TIMESTAMP() - 3600, ${values.userid ?? 798}, '${text}', '', 0, '')`,
  ).then((topic) => {
    ids[name] = { topic: topic.insertId };

    return addMessage(name, 0, text, values);
  }).then((id) => {
    ids[name].first = id;
    cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${id}, last_post_id = ${id} WHERE id = ${ids[name].topic}`);
  });

  const addMessage = (name, parent, text, values = {}) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason, scheduled_time, scheduled_review) VALUES (${parent}, ${ids[name].topic}, ${values.catid ?? 3}, 'ci', ${values.userid ?? 798}, '', '${subject} ${name}', UNIX_TIMESTAMP() - ${values.age ?? 3600}, '127.0.0.1', 0, 0, ${values.hold ?? 0}, 0, 0, 0, 0, 0, '', ${values.scheduled ?? 0}, 0)`,
  ).then((message) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, '${text}')`).then(() => message.insertId));

  const token = (page) => /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];
  const send = (url, body) => cy.request(`${base}&view=home`).then((page) => cy.request({
    method: 'POST', url: `${base}${url}`, form: true, body: { ...body, [token(page)]: '1' }, failOnStatusCode: false, followRedirect: false,
  })).then((response) => expect(response.status, 'the status').to.be.lessThan(400));

  const clean = () => {
    cy.task('queryDB', `SELECT DISTINCT thread AS id FROM #__kunena_messages WHERE subject LIKE '%${stamp}%'`).then((rows) => rows.forEach(({ id }) => {
      cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${id}`);
      cy.task('queryDB', `DELETE h FROM #__kunena_messages_history AS h INNER JOIN #__kunena_messages AS m ON m.id = h.message_id WHERE m.thread = ${id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_logs WHERE topic_id = ${id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${id}`);
    }));
    cy.kunena_fixUserCounters();
    cy.kunena_fixCategoryCounters();
  };

  beforeEach(() => {
    cy.task('queryDB', 'SELECT COUNT(*) AS n FROM #__kunena_messages WHERE catid = 3 AND hold = 1').then((rows) => {
      old.waiting = Number(rows[0].n);
    });
    addTopic('public', 'The first post.');
    cy.then(() => addMessage('public', ids.public.first, 'A scheduled reply.', { hold: 1, age: 60, scheduled: 2000000000 }));
    cy.then(() => addMessage('public', ids.public.first, `An old waiting reply ${stamp}`, { hold: 1, age: 60 * 86400 }));
    addTopic('trashed', 'The first post of a deleted topic.', { hold: 3 });
    cy.then(() => addMessage('trashed', ids.trashed.first, 'A waiting reply of a deleted topic.', { hold: 1, age: 60 }));
  });

  afterEach(clean);

  it('is the number of the posts which its link lists', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.request(`${base}&view=category&layout=list`).then((page) => {
      const link = /<a class="alert-link" href="([^"]*)"[^>]*>([^<]*)<\/a>/g;
      const found = [...page.body.matchAll(link)].map((match) => [match[1].replace(/&amp;/g, '&'), Number(/\d+/.exec(match[2])?.[0])]).filter(([, count]) => count > 0);

      expect(found, 'the link to the waiting posts').to.have.length(1);
      expect(found[0][1], 'the number of the waiting posts').to.eq(old.waiting + 1);
      cy.request({ url: new URL(found[0][0], 'http://localhost').href }).its('body').should('contain', `Cypress pending ${stamp} public`);
    });
  });
});
