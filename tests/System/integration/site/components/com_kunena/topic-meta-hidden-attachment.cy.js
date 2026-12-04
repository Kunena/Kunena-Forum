// The image of the page of a topic (og:image, the structured data) is the first image attached to the first message. An uploaded image
// which is put into [hide] or [confidential] is shown only in that part of the message, but its address was in the head of the page for
// every visitor and the search engines. Such a file is left out, an image of the open text is still taken.
describe('Kunena topic page: an uploaded image of a hidden part in the head of the page', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Cypress attached ${stamp}`;
  const folder = `media/kunena/attachments/cypress-head-${stamp}`;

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

  const addImage = (name, text) => {
    addTopic(name, 'x', { userid: 797 });
    cy.then(() => {
      const file = `${name}${stamp}.png`;

      cy.writeFile(`${Cypress.expose('cmsPath')}/${folder}/${file}`, 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64');
      cy.task('queryDB', `INSERT INTO #__kunena_attachments (mesid, userid, protected, hash, size, folder, filetype, filename, filename_real, caption, inline, status) VALUES (${ids[name].first}, 797, 0, '', 70, '${folder}', 'image/png', '${file}', '${file}', '', 1, 1)`).then((row) => {
        const message = text.replace('FILE', `[attachment=${row.insertId}]${file}[/attachment]`).replace('NAME', `[attachment]${file}[/attachment]`);

        cy.task('queryDB', `UPDATE #__kunena_messages_text SET message = '${message}' WHERE mesid = ${ids[name].first}`);
        cy.task('queryDB', `UPDATE #__kunena_topics SET attachments = 1, first_post_message = '${message}', last_post_message = '${message}' WHERE id = ${ids[name].topic}`);
      });
    });
  };

  const page = (name) => cy.then(() => cy.request(`${base}&view=topic&catid=3&id=${ids[name].topic}`)).its('body');

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_attachments WHERE folder = '${folder}'`);
    cy.task('deleteRelativePath', folder);
    clean();
  });

  it('takes the image of the open text, and not one of a hidden part', () => {
    addImage('open', 'A text FILE');
    addImage('hide', '[hide]FILE[/hide] A text');
    addImage('confidential', '[confidential]FILE[/confidential] A text');
    addImage('named', '[hide]NAME[/hide] A text');
    ['open', 'hide', 'confidential', 'named'].forEach((name) => page(name).then((body) => {
      expect(String(body).includes(`${name}${stamp}.png`), `the image of the topic "${name}" in the page`).to.eq(name === 'open');
    }));
  });
});
