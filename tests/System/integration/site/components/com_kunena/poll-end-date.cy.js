// The end of a poll is a text field of the poll dialog. A date which the parser of PHP does not know (a day-first date like
// 23/10/2030, or a typo) gave an error page after the topic was saved already. Now a date of the format of the date picker is the
// end of that day, a text which is no date is no end, and the topic with its poll is made in every case.
describe('Kunena polls: the end date of a new poll', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  const old = {};

  const newTopic = (name, end) => cy.request(`${base}&view=topic&layout=create&catid=3`).then((page) => {
    const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

    return cy.request({
      method: 'POST',
      url: `${base}&view=topic&task=post`,
      form: true,
      body: {
        catid: 3,
        subject: `Cypress poll end ${name} ${stamp}`,
        message: 'A topic with a poll.',
        poll_title: 'A poll',
        'polloptionsID[new1]': 'Yes',
        'polloptionsID[new2]': 'No',
        poll_time_to_live: end,
        [token]: '1',
      },
      failOnStatusCode: false,
      followRedirect: false,
    }).then((response) => expect(response.status, `the status for the end "${end}"`).to.be.lessThan(500));
  });

  const endOf = (name) => cy.task(
    'queryDB',
    `SELECT CAST(p.polltimetolive AS CHAR) AS ending FROM #__kunena_topics AS t INNER JOIN #__kunena_polls AS p ON p.id = t.poll_id WHERE t.subject = 'Cypress poll end ${name} ${stamp}'`,
  ).then((rows) => (rows.length ? rows[0].ending : null));

  before(() => {
    cy.kunena_setOption('pollEnabled', '1').then((value) => {
      old.pollEnabled = value;
    });
    cy.kunena_setOption('datePickerFormat', 'dd/mm/yyyy').then((value) => {
      old.format = value;
    });
    cy.kunena_setOption('floodProtection', '0').then((value) => {
      old.flood = value;
    });
    cy.task('queryDB', 'SELECT allowPolls FROM #__kunena_categories WHERE id = 3').then((rows) => {
      old.allowPolls = rows[0].allowPolls;
    });
    cy.task('queryDB', 'UPDATE #__kunena_categories SET allowPolls = 1 WHERE id = 3');
  });

  after(() => {
    cy.kunena_setOption('pollEnabled', old.pollEnabled ?? '1');
    cy.kunena_setOption('datePickerFormat', old.format ?? '');
    cy.kunena_setOption('floodProtection', old.flood ?? '0');
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_categories SET allowPolls = ${Number(old.allowPolls)} WHERE id = 3`));
  });

  afterEach(() => {
    cy.task('queryDB', `SELECT id, poll_id FROM #__kunena_topics WHERE subject LIKE 'Cypress poll end % ${stamp}'`).then((rows) => {
      rows.forEach(({ id, poll_id: poll }) => {
        cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_polls_options WHERE pollid = ${poll}`);
        cy.task('queryDB', `DELETE FROM #__kunena_polls WHERE id = ${poll}`);
      });
    });
    cy.task('queryDB', `UPDATE #__kunena_users u SET posts = (SELECT COUNT(*) FROM #__kunena_messages m WHERE m.userid = u.userid AND m.hold = 0) WHERE u.userid = ${user.id}`);
    cy.task('queryDB', "UPDATE #__kunena_categories c SET numTopics = (SELECT COUNT(*) FROM #__kunena_topics t WHERE t.category_id = c.id AND t.hold = 0 AND t.moved_id = 0), numPosts = (SELECT COALESCE(SUM(t.posts), 0) FROM #__kunena_topics t WHERE t.category_id = c.id AND t.hold = 0 AND t.moved_id = 0) WHERE c.id = 3");
  });

  it('takes an end in the format of the date picker as the end of that day', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    newTopic('picker', '23/10/2030');
    endOf('picker').then((ending) => expect(ending, 'the end of the poll').to.eq('2030-10-23 23:59:59'));
  });

  // The end is a time of the user: the end of 23 October in Honolulu (UTC-10, no summer time) is 09:59:59 UTC on 24 October. It
  // was read as UTC, so the poll of a user behind UTC ended on the afternoon of its last day.
  describe('for a user in another time zone', () => {
    let params;

    beforeEach(() => {
      cy.task('queryDB', `SELECT params FROM #__users WHERE id = ${user.id}`).then((rows) => {
        params = rows[0].params;
        const changed = JSON.parse(params || '{}');

        changed.timezone = 'Pacific/Honolulu';
        cy.task('queryDB', `UPDATE #__users SET params = '${JSON.stringify(changed)}' WHERE id = ${user.id}`);
      });
    });

    afterEach(() => {
      cy.then(() => cy.task('queryDB', `UPDATE #__users SET params = '${String(params).replace(/'/g, "\\'")}' WHERE id = ${user.id}`));
    });

    it('takes the end of the day in the time zone of the user', () => {
      cy.doFrontendLogin(user.name, user.password, false);
      newTopic('zone', '2030-10-23');
      endOf('zone').then((ending) => expect(ending, 'the end of the poll in UTC').to.eq('2030-10-24 09:59:59'));
    });

    // The edit form gave the end in UTC to the editor, which sends its day back as a day of the user: every edit of the poll moved
    // its end one day.
    it('gives that day to the form of the edit', () => {
      cy.doFrontendLogin(user.name, user.password, false);
      newTopic('again', '2030-10-23');
      cy.task('queryDB', `SELECT id, first_post_id FROM #__kunena_topics WHERE subject = 'Cypress poll end again ${stamp}'`).then((rows) => {
        cy.request(`${base}&view=topic&layout=edit&catid=3&id=${rows[0].id}&mesid=${rows[0].first_post_id}`).then((page) => {
          expect(/id="ckeditor_dialog_polltimetolive"[^>]*value="([^"]*)"/.exec(page.body)?.[1]).to.eq('2030-10-23 23:59:59');
        });
      });
    });
  });

  // The date field of the poll dialog (<input type="date">) sends the day as yyyy-mm-dd: PHP read it as the start of the day.
  // A cleared field of the end in the edit of the topic is no end: the edit kept the old end, so the poll still closed on it.
  it('takes off the end of a poll whose field is cleared in the edit', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    newTopic('cleared', '2030-10-23');
    cy.task('queryDB', `SELECT t.id, t.first_post_id, p.id AS poll FROM #__kunena_topics AS t INNER JOIN #__kunena_polls AS p ON p.id = t.poll_id WHERE t.subject = 'Cypress poll end cleared ${stamp}'`).then((rows) => {
      const { id, first_post_id: mesid, poll } = rows[0];

      cy.task('queryDB', `SELECT id FROM #__kunena_polls_options WHERE pollid = ${poll} ORDER BY id`).then((options) => {
        cy.request(`${base}&view=topic&catid=3&id=${id}`).then((page) => {
          const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

          return cy.request({
            method: 'POST',
            url: `${base}&view=topic&task=edit`,
            form: true,
            body: {
              catid: 3,
              id,
              mesid,
              subject: `Cypress poll end cleared ${stamp}`,
              message: 'A topic with a poll.',
              poll_title: 'A poll',
              [`polloptionsID[${options[0].id}]`]: 'Yes',
              [`polloptionsID[${options[1].id}]`]: 'No',
              poll_time_to_live: '',
              [token]: '1',
            },
            failOnStatusCode: false,
            followRedirect: false,
          });
        });
      });
    });
    endOf('cleared').then((ending) => expect(ending, 'the end of the poll').to.eq('1000-01-01 00:00:00'));
  });

  it('takes the day of the date field as the end of that day', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    newTopic('field', '2030-10-23');
    endOf('field').then((ending) => expect(ending, 'the end of the poll').to.eq('2030-10-23 23:59:59'));
  });

  it('takes an end which PHP reads as it is', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    newTopic('iso', '2030-10-23 18:00:00');
    endOf('iso').then((ending) => expect(ending, 'the end of the poll').to.eq('2030-10-23 18:00:00'));
  });

  it('makes the poll without an end for a text which is no date', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    newTopic('text', 'next tuesday-ish');
    endOf('text').then((ending) => expect(ending, 'the end of the poll').to.eq('1000-01-01 00:00:00'));
  });
});
