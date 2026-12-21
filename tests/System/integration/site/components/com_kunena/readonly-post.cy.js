// The forum in read-only mode ("Read Only" of the settings, a maintenance) takes no post: the forms are hidden, but the tasks
// checked the rights without the mode (tryAuthorise()), so a reply sent with a token was saved.
// The notice of a refused task is translated: its key was in the language file of the pages (com_kunena.views.ini).
describe('Kunena read-only mode: no post through the tasks', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const user = { name: 'ci-user', password: 'ci-user-17082005-x' };
  const text = `Cypress read-only reply ${stamp}`;
  const old = {};

  beforeEach(() => {
    cy.kunena_setOption('floodProtection', '0').then((value) => {
      old.floodProtection = value ?? null;
    });
  });

  afterEach(() => {
    cy.kunena_setOption('readOnly', old.readOnly ?? '0');
    cy.then(() => cy.kunena_setOption('floodProtection', old.floodProtection));
    cy.task('queryDB', `SELECT mesid FROM #__kunena_messages_text WHERE message = '${text}'`).then((rows) => {
      rows.forEach(({ mesid }) => {
        cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${mesid}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${mesid}`);
      });
    });
    cy.kunena_fixUserCounters();
  });

  it('refuses a reply sent to the task', () => {
    // A topic of the test site which the user may read, and the token of his session (the form of the logout has it).
    cy.task('queryDB', 'SELECT id, category_id, first_post_id FROM #__kunena_topics WHERE hold = 0 AND moved_id = 0 AND locked = 0 ORDER BY id LIMIT 1').then((rows) => {
      const topic = rows[0];

      cy.doFrontendLogin(user.name, user.password, false);
      cy.visit(`${base}&view=topic&catid=${topic.category_id}&id=${topic.id}`);
      cy.kunena_setOption('readOnly', '1').then((value) => {
        old.readOnly = value ?? '0';
      });
      cy.document().then((doc) => {
        const token = [...doc.querySelectorAll('input[type="hidden"][value="1"]')].map((input) => input.name).find((field) => /^[0-9a-f]{32}$/.test(field));

        expect(token, 'the token of the session').to.match(/^[0-9a-f]{32}$/);

        return cy.request({
          method: 'POST',
          url: `${base}&view=topic&task=post`,
          form: true,
          body: { catid: topic.category_id, parentid: topic.first_post_id, subject: `Re: ${stamp}`, message: text, [token]: '1' },
          failOnStatusCode: false,
        });
      });
      cy.task('queryDB', `SELECT COUNT(*) AS n FROM #__kunena_messages_text WHERE message = '${text}'`).then((found) => {
        expect(Number(found[0].n), 'the reply is not saved').to.eq(0);
      });
    });
  });

  // The other tasks which change the forum, as a subscription: their buttons are hidden, a link with the token was done.
  it('refuses a subscription sent to the task', () => {
    cy.task('queryDB', 'SELECT id, category_id FROM #__kunena_topics WHERE hold = 0 AND moved_id = 0 ORDER BY id DESC LIMIT 1').then((rows) => {
      const topic = rows[0];

      cy.task('queryDB', `SELECT subscribed FROM #__kunena_user_topics WHERE user_id = 798 AND topic_id = ${topic.id}`).then((before) => {
        old.subscribed = before.length ? Number(before[0].subscribed) : null;
      });
      cy.doFrontendLogin(user.name, user.password, false);
      cy.visit(`${base}&view=topic&catid=${topic.category_id}&id=${topic.id}`);
      cy.kunena_setOption('readOnly', '1').then((value) => {
        old.readOnly = value ?? '0';
      });
      cy.document().then((doc) => {
        const token = [...doc.querySelectorAll('input[type="hidden"][value="1"]')].map((input) => input.name).find((field) => /^[0-9a-f]{32}$/.test(field));

        return cy.request({ url: `${base}&view=topic&task=subscribe&catid=${topic.category_id}&id=${topic.id}&${token}=1`, failOnStatusCode: false });
      }).then((page) => {
        // The reason is a text, not the name of its key: the key was in the language file of the pages, which a task does not load.
        expect(page.body, 'the notice of the refusal').to.not.contain('COM_KUNENA_WARNING_READONLY');
      });
      cy.task('queryDB', `SELECT subscribed FROM #__kunena_user_topics WHERE user_id = 798 AND topic_id = ${topic.id}`).then((after) => {
        const now = after.length ? Number(after[0].subscribed) : null;

        // Put back as it was when the old code subscribed him.
        if (now !== old.subscribed) {
          cy.task('queryDB', old.subscribed === null
            ? `DELETE FROM #__kunena_user_topics WHERE user_id = 798 AND topic_id = ${topic.id} AND posts = 0 AND owner = 0`
            : `UPDATE #__kunena_user_topics SET subscribed = ${old.subscribed} WHERE user_id = 798 AND topic_id = ${topic.id}`);
        }

        expect(now, 'the subscription is not changed').to.eq(old.subscribed);
      });
    });
  });
});
