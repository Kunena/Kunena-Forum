// With the private messages turned off in the configuration the private part of an older post is not shown any more. That was so with the
// profile of the author at the left or right of the post only (template option avatarPosition): at the top or bottom it was still there.
describe('Kunena private part: an older one with the private messages turned off', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Cypress private position ${stamp}`;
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
    cy.kunena_setOption('privateMessage', '1').then((value) => {
      old.privateMessage = value ?? null;
    });
    cy.readFile(params).then((text) => {
      original = text;
    });
  });

  after(() => {
    cy.then(() => cy.writeFile(params, original));
    cy.kunena_setOption('privateMessage', old.privateMessage);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  beforeEach(() => {
    addTopic('own', 'The open text.');
    cy.then(() => cy.task('queryDB', `INSERT INTO #__kunena_private (parent_id, author_id, created_at, attachments, subject, body, params) VALUES (0, 798, NOW(), 0, '', 'zqxpart${stamp}', '{"receivers":{"users":[798],"posts":[${ids.own.first}]}}')`)).then((note) => {
      ids.note = note.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_private_user_map (private_id, user_id) VALUES (${note.insertId}, 798)`);
      cy.task('queryDB', `INSERT INTO #__kunena_private_post_map (private_id, message_id) VALUES (${note.insertId}, ${ids.own.first})`);
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_private_post_map WHERE private_id = ${ids.note}`);
    cy.task('queryDB', `DELETE FROM #__kunena_private_user_map WHERE private_id = ${ids.note}`);
    cy.task('queryDB', `DELETE FROM #__kunena_private WHERE id = ${ids.note}`);
    clean();
  });

  ['left', 'top', 'bottom'].forEach((position) => {
    it(`is not shown with the profile at the ${position}`, () => {
      const page = () => cy.setCookie('kunena_template', 'aurelia').then(() => cy.request(`${base}&view=topic&catid=3&id=${ids.own.topic}`)).its('body').then((body) => String(body).includes(`zqxpart${stamp}`));

      cy.then(() => cy.writeFile(params, /^avatarPosition=.*$/m.test(original) ? original.replace(/^avatarPosition=.*$/m, `avatarPosition="${position}"`) : `${original.trimEnd()}\navatarPosition="${position}"\n`));
      cy.task('deleteRelativePath', 'cache/com_kunena_template');
      cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
      cy.kunena_setOption('privateMessage', '1');
      page().should('eq', true);
      cy.kunena_setOption('privateMessage', '0');
      page().should('eq', false);
    });
  });
});
