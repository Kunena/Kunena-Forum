// The edit of a message and the subject of its topic.
// - The edit of the first post sets the subject of the topic only when the subject of the post was changed: a moderator who renamed
//   the topic (the moderate form changes the topic, not the first post) saw the old subject come back when the author fixed a typo.
// - An edit which empties the text deletes the message, and nothing else of the edit is kept: the new subject (and icon) of the
//   topic were set before, and the delete saved them with the topic.
describe('Kunena edit: the subject of the topic', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  const ids = {};
  const old = {};
  const topicSubject = `Cypress renamed topic ${stamp}`;
  const postSubject = `Cypress old subject ${stamp}`;

  const addMessage = (parent, subject) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (${parent}, ${ids.topic}, 3, 'author', ${user.id}, '', '${subject}', UNIX_TIMESTAMP(), '127.0.0.1', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
  ).then((message) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'A text.')`).then(() => message.insertId));

  const edit = (mesid, subject, message) => cy.request(`${base}&view=topic&catid=3&id=${ids.topic}`).then((page) => {
    const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

    return cy.request({
      method: 'POST',
      url: `${base}&view=topic&task=edit`,
      form: true,
      body: { catid: 3, id: ids.topic, mesid, subject, message, [token]: '1' },
      failOnStatusCode: false,
      followRedirect: false,
    });
  });

  const topic = () => cy.task('queryDB', `SELECT subject FROM #__kunena_topics WHERE id = ${ids.topic}`).then((rows) => rows[0].subject);

  before(() => {
    [['userEdit', '1'], ['allowChangeSubject', '1'], ['userDeleteMessage', '2']].forEach(([name, value]) => cy.kunena_setOption(name, value).then((before) => {
      old[name] = before ?? null;
    }));
  });

  after(() => {
    Object.keys(old).forEach((name) => cy.kunena_setOption(name, old[name]));
  });

  beforeEach(() => {
    // A topic of the user which a moderator renamed (its first post keeps the old subject), with a reply of the user.
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, '${topicSubject}', 0, 0, 0, 0, 0, 2, 0, 0, 0, 0, 0, UNIX_TIMESTAMP(), ${user.id}, 'x', '', 0, UNIX_TIMESTAMP(), ${user.id}, 'x', '', 0, '')`,
    ).then((row) => {
      ids.topic = row.insertId;

      return addMessage(0, postSubject);
    }).then((first) => {
      ids.first = first;

      return addMessage(first, `Re: ${postSubject}`);
    }).then((reply) => {
      ids.reply = reply;
      cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${ids.first}, last_post_id = ${reply} WHERE id = ${ids.topic}`);
      cy.task('queryDB', `INSERT INTO #__kunena_user_topics (user_id, topic_id, category_id, posts, last_post_id, owner, favorite, subscribed, params) VALUES (${user.id}, ${ids.topic}, 3, 2, ${reply}, 1, 0, 0, '')`);
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
  });

  it('keeps the name which a moderator gave the topic when the first post is edited without a new subject', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    edit(ids.first, postSubject, 'A text without a typo.');
    cy.task('queryDB', `SELECT message FROM #__kunena_messages_text WHERE mesid = ${ids.first}`).then((rows) => expect(rows[0].message, 'the edit is saved').to.eq('A text without a typo.'));
    topic().then((subject) => expect(subject, 'the subject of the topic').to.eq(topicSubject));
  });

  it('keeps the subject of the topic when an edit which empties the text deletes the message', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    edit(ids.reply, `Cypress new subject ${stamp}`, '[b][/b]');
    cy.task('queryDB', `SELECT hold FROM #__kunena_messages WHERE id = ${ids.reply}`).then((rows) => expect(rows[0].hold, 'the reply is deleted').to.eq(2));
    topic().then((subject) => expect(subject, 'the subject of the topic').to.eq(topicSubject));
  });
});
