// With "Allow change subject" off a moderator of the category may change the subject of his reply (the full form and the save allow
// it): the quick reply asked for a moderator of the whole forum, and the field was disabled for a moderator of the category.
describe('Kunena quick reply: the subject for a moderator of the category', () => {
  const old = {};

  before(() => {
    cy.kunena_setOption('allowChangeSubject', '0').then((value) => {
      old.allow = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('allowChangeSubject', old.allow);
  });

  beforeEach(() => {
    // ci-user moderates category 3 (topic 9 is in it).
    cy.task('queryDB', "INSERT INTO #__kunena_user_categories (user_id, category_id, role, allreadtime, subscribed, params) VALUES (798, 3, 1, 0, 0, '')");
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  afterEach(() => {
    cy.task('queryDB', 'DELETE FROM #__kunena_user_categories WHERE user_id = 798 AND category_id = 3');
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  it('lets him change the subject', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.request('/index.php?option=com_kunena&view=topic&catid=3&id=9').its('body').then((body) => {
      const inputs = String(body).match(/<input[^>]*name="subject"[^>]*>/g) || [];
      const visible = inputs.filter((input) => !/type="hidden"/.test(input));

      expect(visible, 'the subject fields of the quick replies').to.have.length.greaterThan(0);
      visible.forEach((input) => expect(input, 'a subject field').not.to.match(/\sdisabled/));
    });
  });
});
