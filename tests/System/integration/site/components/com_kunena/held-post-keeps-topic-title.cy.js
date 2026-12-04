// The title of a topic is public. The author of a topic renames it with a reply of another subject or with an edit of his first
// post, also when that post waits for the approval of a moderator: the post was hidden, its new title was in all the lists at once.
// The topic keeps its title until the first post is approved, a waiting reply does not rename it.
describe('Kunena topics: a post which waits for approval does not rename its topic', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Cypress title ${stamp}`;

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

  const title = (name) => cy.then(() => cy.task('queryDB', `SELECT subject, hold FROM #__kunena_topics WHERE id = ${ids[name].topic}`)).then((rows) => rows[0].subject);
  const holdOf = (id) => cy.task('queryDB', `SELECT hold FROM #__kunena_messages WHERE id = ${id}`).then((rows) => Number(rows[0].hold));

  before(() => {
    ['allowChangeSubject', 'floodProtection'].forEach((name) => cy.kunena_setOption(name, name === 'allowChangeSubject' ? '1' : '0').then((value) => {
      old[name] = value ?? null;
    }));
    cy.task('queryDB', 'SELECT review FROM #__kunena_categories WHERE id = 3').then((rows) => {
      old.review = Number(rows[0].review);
    });
    cy.task('queryDB', 'UPDATE #__kunena_categories SET review = 1 WHERE id = 3');
  });

  after(() => {
    cy.then(() => {
      cy.task('queryDB', `UPDATE #__kunena_categories SET review = ${old.review} WHERE id = 3`);
      cy.kunena_setOption('allowChangeSubject', old.allowChangeSubject);
      cy.kunena_setOption('floodProtection', old.floodProtection);
    });
  });

  beforeEach(() => {
    addTopic('public', 'The first post.');
    cy.then(() => addMessage('public', ids.public.first, 'A reply of somebody else.', { userid: 797, age: 1800 })).then((id) => {
      ids.public.reply = id;
      cy.task('queryDB', `UPDATE #__kunena_topics SET posts = 2, last_post_id = ${id}, last_post_userid = 797 WHERE id = ${ids.public.topic}`);
    });
  });

  afterEach(clean);

  it('keeps the title for a reply which waits', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.then(() => send('&view=topic&task=post', { catid: 3, id: ids.public.topic, parentid: ids.public.first, subject: `Buy pills ${stamp}`, message: `A waiting reply ${stamp}` }));
    cy.then(() => cy.task('queryDB', `SELECT id FROM #__kunena_messages WHERE thread = ${ids.public.topic} AND hold = 1`)).its('length').should('eq', 1);
    title('public').should('eq', `${subject} public`);
  });

  it('gives the title of an edited first post to the topic when the post is approved', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.then(() => send('&view=topic&task=edit', { catid: 3, id: ids.public.topic, mesid: ids.public.first, subject: `Edited ${stamp}`, message: 'The first post, edited.' }));
    cy.then(() => holdOf(ids.public.first)).should('eq', 1);
    title('public').should('eq', `${subject} public`);

    cy.clearCookies();
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.then(() => cy.request(`${base}&view=home`)).then((page) => cy.request({ url: `${base}&view=topic&task=approve&catid=3&id=${ids.public.topic}&mesid=${ids.public.first}&${token(page)}=1`, failOnStatusCode: false }));
    cy.then(() => holdOf(ids.public.first)).should('eq', 0);
    title('public').should('eq', `Edited ${stamp}`);
  });
});
