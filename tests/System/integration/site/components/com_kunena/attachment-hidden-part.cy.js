// A file which is put into [hide] or [confidential] is shown only in that part of the post. Its address (view=attachment&id=N, the numbers
// follow each other) gave it to everybody who may read the post. It is for who may see the part. [private] too, which the page shows to
// nobody: its file was given to every reader.
describe('Kunena attachments: a file in a hidden part of a post', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Cypress hidden file ${stamp}`;
  const folder = `media/kunena/attachments/cypress-hidden-${stamp}`;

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

  const addFile = (name, text) => {
    addTopic(name, 'x', { userid: 797 });
    cy.then(() => {
      cy.writeFile(`${Cypress.expose('cmsPath')}/${folder}/${name}.txt`, `the file ${name}`);
      cy.task('queryDB', `INSERT INTO #__kunena_attachments (mesid, userid, protected, hash, size, folder, filetype, filename, filename_real, caption, inline, status) VALUES (${ids[name].first}, 797, 0, '', 12, '${folder}', 'text/plain', '${name}.txt', '${name}.txt', '', 1, 1)`).then((row) => {
        ids[name].file = row.insertId;
        cy.task('queryDB', `UPDATE #__kunena_messages_text SET message = '${text.replace('FILE', `[attachment=${row.insertId}]${name}.txt[/attachment]`)}' WHERE mesid = ${ids[name].first}`);
      });
    });
  };
  const given = (name) => cy.then(() => cy.request({ url: `${base}&view=attachment&id=${ids[name].file}&format=raw`, failOnStatusCode: false })).then((response) => String(response.body).includes(`the file ${name}`));

  before(() => {
    cy.kunena_setOption('showFileForGuest', '1').then((value) => {
      old.showFileForGuest = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('showFileForGuest', old.showFileForGuest);
  });

  beforeEach(() => {
    addFile('open', 'A text FILE');
    addFile('hide', 'A text [hide]FILE[/hide]');
    addFile('conf', 'A text [confidential]FILE[/confidential]');
    addFile('priv', 'A text [private]FILE[/private]');
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_attachments WHERE folder = '${folder}'`);
    cy.task('deleteRelativePath', folder);
    clean();
  });

  it('is given to who may see that part', () => {
    given('open').should('eq', true);
    given('hide').should('eq', false);
    given('conf').should('eq', false);
    given('priv').should('eq', false);
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    given('hide').should('eq', true);
    given('conf').should('eq', false);
    given('priv').should('eq', false);
    cy.clearCookies();
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    given('conf').should('eq', true);
    given('priv').should('eq', true);
  });
});
