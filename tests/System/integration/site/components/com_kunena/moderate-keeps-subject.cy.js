// The moderate form sends the subject of the topic with every save, also when only the icon is changed. It was read without everything
// which looks like HTML: "List<string> in C#" became "List in C#". The title of a poll was cut in the same way.
describe('Kunena moderate form: a subject with a "<"', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `If x<5 and y>3 ${stamp}`;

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
    addTopic('own', 'The first post.');
  });

  afterEach(clean);

  it('stays as it is', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.then(() => send('&view=topic', { task: 'move', catid: 3, id: ids.own.topic, targetcategory: 3, targettopic: 0, subject: `${subject} own`, topic_emoticon: 0 }));
    cy.then(() => cy.task('queryDB', `SELECT subject FROM #__kunena_topics WHERE id = ${ids.own.topic}`)).then((rows) => expect(rows[0].subject).to.equal(`${subject} own`));
  });

  it('stays as it is in the title of a poll', () => {
    const title = `Use List<string>? ${stamp}`;

    cy.task('queryDB', 'SELECT allowPolls FROM #__kunena_categories WHERE id = 3').then((rows) => {
      old.allowPolls = Number(rows[0].allowPolls);
    });
    cy.task('queryDB', 'UPDATE #__kunena_categories SET allowPolls = 1 WHERE id = 3');
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    send('&view=topic&task=post', { catid: 3, subject: `Poll ${stamp}`, message: 'A topic with a poll.', poll_title: title, 'polloptionsID[new1]': 'Yes', 'polloptionsID[new2]': 'No' });
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_categories SET allowPolls = ${old.allowPolls} WHERE id = 3`));
    cy.task('queryDB', `SELECT p.id, p.title FROM #__kunena_polls AS p INNER JOIN #__kunena_topics AS t ON t.id = p.threadid WHERE t.subject = 'Poll ${stamp}'`).then((rows) => {
      expect(rows, 'the poll').to.have.length(1);
      cy.task('queryDB', `DELETE FROM #__kunena_polls_options WHERE pollid = ${rows[0].id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_polls WHERE id = ${rows[0].id}`);
      cy.then(() => expect(rows[0].title).to.equal(title));
    });
  });
});
