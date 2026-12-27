// What a user wrote must come back when it could not be used: a draft which was refused (no category was chosen, 50 drafts already) gave
// an error and an empty form; a draft which was opened and reloaded gave an empty form too, and its next save wrote that over the draft
// (a post deleted it); the date of a scheduled reply was not kept in its draft, so the reply was published at once.
describe('Kunena drafts: the fields come back', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const subject = `Cypress kept draft ${stamp}`;
  const text = `The text of the draft ${stamp}`;

  const token = (page) => /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];
  const saveDraft = (fields) => cy.request(`${base}&view=home`).then((page) => cy.request({
    method: 'POST', url: `${base}&view=topic&task=savedraft`, form: true, body: { subject, message: text, ...fields, [token(page)]: '1' }, failOnStatusCode: false, followRedirect: false,
  }));
  const openDraft = () => cy.task('queryDB', `SELECT id FROM #__kunena_drafts WHERE subject = '${subject}'`).then((rows) => {
    expect(rows, 'the draft').to.have.length(1);

    return cy.request(`${base}&view=home`).then((page) => cy.request(`${base}&view=topic&task=loaddraft&draftid=${rows[0].id}&${token(page)}=1`)).then((page) => ({ page, id: rows[0].id }));
  });

  beforeEach(() => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_drafts WHERE subject = '${subject}'`);
  });

  it('are in the form after the draft was refused', () => {
    saveDraft({ catid: 0 });
    cy.task('queryDB', `SELECT id FROM #__kunena_drafts WHERE subject = '${subject}'`).its('length').should('eq', 0);
    cy.request(`${base}&view=topic&layout=create&catid=3`).its('body').should('contain', text).and('contain', subject);
  });

  it('are in the form after it is loaded again', () => {
    saveDraft({ catid: 3 });
    openDraft().then(({ page, id }) => {
      expect(page.body, 'the form of the draft').to.contain(text);
      // The address of the form which the link of the draft leads to, loaded again.
      const address = page.redirects.at(-1).replace(/^\d+: /, '');

      expect(address, 'the address of the form').to.match(new RegExp(`draftid[-=]${id}\\b`));
      cy.request(address).its('body').should('contain', text).and('contain', subject);
      // Only the draft, not another form.
      cy.request(`${base}&view=topic&layout=create&catid=3`).its('body').should('not.contain', text);
    });
  });

  it('can be read in the list of the drafts', () => {
    saveDraft({ catid: 3, message: `<b>First</b> line\nSecond line ${stamp}` });
    cy.request(`${base}&view=topic&layout=drafts`).then((page) => {
      const texts = [...new DOMParser().parseFromString(page.body, 'text/html').querySelectorAll('details > div')].map((one) => one.textContent);

      expect(texts).to.include(`<b>First</b> line\nSecond line ${stamp}`);
    });
  });

  it('have the date of a scheduled reply and the poll of a topic', () => {
    saveDraft({ catid: 3, id: 9, parentid: 10, scheduled_time: '2030-05-06T07:08' });
    openDraft().its('page.body').should('contain', '2030-05-06T07:08');
    cy.task('queryDB', `DELETE FROM #__kunena_drafts WHERE subject = '${subject}'`);
    saveDraft({ catid: 3, poll_title: `Poll ${stamp}`, 'polloptionsID[new1]': 'First "choice"', 'polloptionsID[new2]': 'Second', poll_time_to_live: '2030-10-23' });
    openDraft().its('page.body').should('contain', `name="poll_title" value="Poll ${stamp}"`).and('contain', 'name="polloptionsID[new1]" value="First &quot;choice&quot;"').and('contain', 'name="poll_time_to_live" value="2030-10-23"');
  });

  it('have the poll of a topic which was refused', () => {
    let old;

    cy.kunena_setOption('urlSubjectTopic', '1').then((value) => {
      old = value ?? null;
    });
    cy.request(`${base}&view=home`).then((page) => cy.request({
      method: 'POST',
      url: `${base}&view=topic&task=post`,
      form: true,
      body: { catid: 3, subject: `${subject} http://example.com`, message: text, poll_title: `Poll ${stamp}`, 'polloptionsID[new1]': 'First', 'polloptionsID[new2]': 'Second', [token(page)]: '1' },
      failOnStatusCode: false,
      followRedirect: false,
    }));
    cy.request(`${base}&view=topic&layout=create&catid=3`).then((page) => {
      cy.kunena_setOption('urlSubjectTopic', old).then(() => {
        expect(page.body).to.contain(text).and.to.contain('name="polloptionsID[new2]" value="Second"');
      });
    });
  });

  it('have the tags of a topic, refused or in a draft', () => {
    let old;
    let tag;
    const chosen = (body) => [...new DOMParser().parseFromString(body, 'text/html').querySelectorAll('#topic-tags option[selected]')].map((option) => Number(option.value));

    cy.kunena_setOption('enableTags', '1').then((value) => {
      old = value ?? null;
    });
    cy.request(`${base}&view=topic&layout=create&catid=3`).then((page) => {
      tag = Number(new DOMParser().parseFromString(page.body, 'text/html').querySelector('#topic-tags option').value);
    });
    cy.then(() => saveDraft({ catid: 0, topic_tags_present: 1, 'topic_tags[]': tag }));
    cy.request(`${base}&view=topic&layout=create&catid=3`).then((page) => {
      const refused = chosen(page.body);

      saveDraft({ catid: 3, topic_tags_present: 1, 'topic_tags[]': tag });
      openDraft().then((draft) => {
        cy.kunena_setOption('enableTags', old).then(() => {
          expect(refused, 'the form of the refused one').to.deep.equal([tag]);
          expect(chosen(draft.page.body), 'the form of the draft').to.deep.equal([tag]);
        });
      });
    });
  });
});
