// The files of a message which are not in its text are listed under it. Each place of the profile (template option avatarPosition: left
// and right, top, bottom) had its own rules for that list: with top and bottom a protected file was shown to nobody but the moderators,
// with top a moderator got a second, empty list and the letter "s", and with left a guest got an empty box under a message whose only
// file is in its text, and a list without its title. The three have the same list now.
describe('Kunena messages: the list of the attachments', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Cypress files ${stamp}`;
  const folder = `media/kunena/attachments/cypress-card-${stamp}`;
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

  const addFile = (name, isProtected, inline) => cy.then(() => {
    const file = `${name}.zip`;

    cy.writeFile(`${Cypress.expose('cmsPath')}/${folder}/${file}`, 'x');
    cy.task('queryDB', `INSERT INTO #__kunena_attachments (mesid, userid, protected, hash, size, folder, filetype, filename, filename_real, caption, inline, status) VALUES (${ids[name].first}, 797, ${isProtected}, '', 1, '${folder}', 'application/zip', '${file}', '${file}', '', ${inline}, 1)`);
    cy.task('queryDB', `UPDATE #__kunena_topics SET attachments = 1 WHERE id = ${ids[name].topic}`);
  });
  // The file is in the text of its post.
  const insertFile = (name) => cy.then(() => cy.task('queryDB', `UPDATE #__kunena_messages_text AS t INNER JOIN #__kunena_attachments AS a ON a.mesid = t.mesid SET t.message = CONCAT('A text. [attachment=', a.id, ']${name}.zip[/attachment]') WHERE t.mesid = ${ids[name].first}`));

  // The lists of the page: how many, with their title, with the file.
  // The test site may use another template (Agora): the cookie shows this visitor the forum in Aurelia.
  const lists = (name) => cy.setCookie('kunena_template', 'aurelia').then(() => cy.request(`${base}&view=topic&catid=3&id=${ids[name].topic}`)).then((page) => {
    const parts = String(page.body).split('class="card-body kattach').slice(1).map((part) => part.slice(0, part.indexOf('</ul>')));

    expect(page.body, 'a stray letter').not.to.match(/<\/div>s\s/);

    return { lists: parts.length, files: parts.filter((part) => part.includes(`${name}.zip`)).length, titles: (page.body.match(/card-header px-4">Attachments:?</g) ?? []).length };
  });

  before(() => {
    cy.kunena_setOption('showFileForGuest', '1').then((value) => {
      old.showFileForGuest = value ?? null;
    });
    cy.readFile(params).then((text) => {
      original = text;
    });
  });

  after(() => {
    cy.then(() => cy.writeFile(params, original));
    cy.then(() => Object.entries(old).forEach(([name, value]) => cy.kunena_setOption(name, value)));
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  beforeEach(() => {
    ['normal', 'guard', 'inline', 'lost'].forEach((name) => addTopic(name, 'A text.', { userid: 797 }));
    addFile('normal', 0, 0);
    addFile('guard', 1, 0);
    addFile('inline', 0, 1);
    insertFile('inline');
    addFile('lost', 0, 1);
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_attachments WHERE folder = '${folder}'`);
    cy.task('deleteRelativePath', folder);
    clean();
  });

  ['left', 'top', 'bottom'].forEach((position) => {
    it(`is the same with the profile at the ${position}`, () => {
      const one = { lists: 1, files: 1, titles: 1 };
      const none = { lists: 0, files: 0, titles: 0 };

      cy.then(() => cy.writeFile(params, /^avatarPosition=.*$/m.test(original) ? original.replace(/^avatarPosition=.*$/m, `avatarPosition="${position}"`) : `${original.trimEnd()}\navatarPosition="${position}"\n`));
      cy.task('deleteRelativePath', 'cache/com_kunena_template');

      lists('normal').should('deep.equal', one);
      lists('inline').should('deep.equal', none);
      // "Insert" marks a file as a part of the text at once. When the edit is cancelled, or the tag is taken out again, the file was
      // neither in the text nor in the list.
      lists('lost').should('deep.equal', one);

      cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
      lists('normal').should('deep.equal', one);
      lists('guard').should('deep.equal', one);
      lists('inline').should('deep.equal', none);

      cy.clearCookies();
      cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
      lists('normal').should('deep.equal', one);
      lists('guard').should('deep.equal', one);
    });
  });
});
