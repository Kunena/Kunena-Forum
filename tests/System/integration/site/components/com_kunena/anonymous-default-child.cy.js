// The form of a new topic opened on a section puts the topic in a category below it (the first one where the user may write): the
// box "post as anonymous" is shown by that category, its default ("anonymous by default") was the one of the section.
describe('Kunena new topic: the anonymous default of the category which gets the topic', () => {
  const stamp = Date.now();
  const ids = {};

  const category = (parent, name, anonymous) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, allowAnonymous, postAnonymous, params, iconset) VALUES (${parent}, '${name} ${stamp}', 'cypress-${name.toLowerCase()}-${stamp}', '', '', '', '', '', 'joomla.level', 1, 1, 1, 8, 1, 99, 1, ${anonymous}, ${anonymous}, '{}', 'default')`,
  ).then((result) => cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-${name.toLowerCase()}-${stamp}', 'catid', ${result.insertId}, 0)`).then(() => result.insertId));

  beforeEach(() => {
    category(0, 'Section', 0).then((section) => {
      ids.section = section;
      category(section, 'Child', 1).then((child) => {
        ids.child = child;
      });
    });
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE alias IN ('cypress-section-${stamp}', 'cypress-child-${stamp}')`);
    cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE id IN (${ids.section}, ${ids.child})`);
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  it('ticks the box by the default of the child', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.then(() => cy.request(`/index.php?option=com_kunena&view=topic&layout=create&catid=${ids.section}`)).its('body').then((body) => {
      const box = /<input[^>]*id="kanonymous"[^>]*>/.exec(String(body));

      expect(box, 'the anonymous box').not.to.eq(null);
      expect(box[0], 'the box').to.contain('checked');
    });
  });
});
