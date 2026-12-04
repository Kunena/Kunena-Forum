// The title of a list of topics says how many of its topics have unread posts. The filter bar and the pages load another list without a
// new page: the number stayed the one of the first list.
describe('Kunena topic lists: the number of unread topics after a filter', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Cypress unread badge ${stamp}`;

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
    addTopic('new', 'A topic of somebody else.', { userid: 797, age: 60 });
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_time = UNIX_TIMESTAMP() - 60, last_post_time = UNIX_TIMESTAMP() - 60 WHERE id = ${ids.new.topic}`));
  });

  afterEach(clean);

  ['aurelia', 'agora'].forEach((template) => {
    it(`is the one of the filtered list (${template})`, () => {
      cy.setCookie('kunena_template', template);
      cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
      cy.setCookie('kunena_template', template);
      cy.visit(`${base}&view=topics&layout=default&mode=topics&fq=${encodeURIComponent(subject)}`);
      cy.contains('.badge', /^1 unread$/).should('exist').and('not.have.attr', 'hidden');
      cy.intercept('GET', '**fq=nothing*').as('list');
      cy.get('input[name="fq"]').first().clear({ force: true }).type(`nothing${stamp}`, { force: true });
      cy.wait('@list');
      cy.contains('tr[data-topic-id]', subject).should('not.exist');
      cy.get('body').then(($body) => {
        const shown = [...$body[0].querySelectorAll('.badge')].filter((badge) => /\bunread$/.test(badge.textContent.trim()) && !badge.hidden);

        expect(shown.map((badge) => badge.textContent.trim()), 'the number of the empty list').to.deep.equal([]);
      });
      cy.intercept('GET', '**fq=Cypress*').as('back');
      cy.get('input[name="fq"]').first().clear({ force: true }).type(subject, { force: true });
      cy.wait('@back');
      cy.contains('tr[data-topic-id]', subject).should('exist');
      cy.contains('.badge', /^1 unread$/).should('exist').and('not.have.attr', 'hidden');
    });
  });
});
