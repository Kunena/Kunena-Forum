// The restore of chosen posts (task topics.restore_posts) restores deleted posts only, as the restore of one post: a post which
// waits for a moderator (a reply held for review) was published without its approval and without the mails of the approval.
describe('Kunena moderation: the restore of chosen posts', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};

  const hold = (id) => cy.task('queryDB', `SELECT hold FROM #__kunena_messages WHERE id = ${id}`).then((rows) => Number(rows[0].hold));

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress restore ${stamp}', 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, UNIX_TIMESTAMP() - 60, 798, 'x', '', 0, UNIX_TIMESTAMP() - 60, 798, 'x', '', 0, '')`,
    ).then((topic) => {
      ids.topic = topic.insertId;
      // With the time of the trash: the scheduled task which empties the trash deletes a post without one, also in the middle of this test.
      const message = (parent, held, time) => `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason, deleted_time) VALUES (${parent}, ${topic.insertId}, 3, 'ci-user', 798, '', 'Cypress restore ${stamp}', UNIX_TIMESTAMP() - ${time}, '127.0.0.2', 0, 0, ${held}, 0, 0, 0, 0, 0, '', ${held === 2 ? 'UNIX_TIMESTAMP()' : 0})`;

      const text = (id) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${id}, 'A post.')`);

      cy.task('queryDB', message(0, 0, 60)).then((first) => {
        text(first.insertId);
        ids.first = first.insertId;
        cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${first.insertId}, last_post_id = ${first.insertId} WHERE id = ${topic.insertId}`);
        cy.task('queryDB', message(first.insertId, 1, 30)).then((held) => {
          ids.held = held.insertId;
          text(held.insertId);
        });
        cy.task('queryDB', message(first.insertId, 2, 20)).then((deleted) => {
          ids.deleted = deleted.insertId;
          text(deleted.insertId);
        });
      });
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
    cy.kunena_fixUserCounters();
    cy.kunena_fixCategoryCounters();
  });

  it('restores the deleted post and leaves the post which waits for a moderator', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({ method: 'POST', url: `${base}&view=topics&task=restore_posts`, form: true, body: { [`posts[${ids.held}]`]: '1', [`posts[${ids.deleted}]`]: '1', [token]: '1' }, failOnStatusCode: false, followRedirect: false });
    });

    cy.then(() => hold(ids.deleted)).should('eq', 0);
    cy.then(() => hold(ids.held)).should('eq', 1);
  });
});
