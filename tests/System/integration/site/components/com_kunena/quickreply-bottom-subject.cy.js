// The quick reply which is always open under the posts (template option "Quick reply") answers the last post, but it sent the subject of the
// first post of the page. When the topic was renamed since, the reply of its author or of a moderator gave the topic its old name again.
describe('Kunena quick reply under the posts: the subject', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Cypress old name ${stamp}`;
  const params = `${Cypress.expose('cmsPath')}/components/com_kunena/template/aurelia/config/params.ini`;
  let original;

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

  before(() => {
    cy.kunena_setOption('quickReply', '1').then((value) => {
      old.quickReply = value ?? null;
    });
    cy.readFile(params).then((text) => {
      original = text;

      return cy.writeFile(params, /^quick=.*$/m.test(text) ? text.replace(/^quick=.*$/m, 'quick="2"') : `${text.trimEnd()}\nquick="2"\n`);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  after(() => {
    cy.then(() => cy.writeFile(params, original));
    cy.kunena_setOption('quickReply', old.quickReply);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  beforeEach(() => {
    addTopic('own', 'The first post.');
    cy.then(() => addMessage('own', ids.own.first, 'Solved.', { age: 1800 })).then((id) => {
      cy.task('queryDB', `UPDATE #__kunena_messages SET subject = 'New name ${stamp}' WHERE id = ${id}`);
      cy.task('queryDB', `UPDATE #__kunena_topics SET subject = 'New name ${stamp}', posts = 2, last_post_id = ${id} WHERE id = ${ids.own.topic}`);
      ids.own.last = id;
    });
  });

  afterEach(clean);

  it('is the one of the post which it answers', () => {
    cy.setCookie('kunena_template', 'aurelia');
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.setCookie('kunena_template', 'aurelia');
    cy.then(() => cy.request(`${base}&view=topic&catid=3&id=${ids.own.topic}`)).then((page) => {
      const doc = new DOMParser().parseFromString(page.body, 'text/html');
      const form = [...doc.querySelectorAll('form')].find((item) => item.querySelector(`[name="parentid"][value="${ids.own.last}"]`) && item.querySelector('[name="subject"]'));

      expect(form, 'the form under the posts').to.not.equal(undefined);
      expect([...form.querySelectorAll('[name="subject"]')].map((field) => field.value)).to.include(`New name ${stamp}`).and.not.include(`${subject} own`);
    });
  });
});
