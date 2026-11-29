// A saved number out of the range of its field (saved before the field had that range, as the grace time of the edit of
// Kunena 6, or by an import) does not block the save of the configuration of the forum: the save checks every field with its
// range, so none of the settings could be saved any more, and the field was hidden (showon) or in another tab. The page shows
// the value at the nearest end of the range, which is saved.
describe('Kunena configuration: a saved number out of its range', () => {
  const old = {};

  before(() => {
    // The grace time of the edit has 86400 as its maximum.
    cy.kunena_setOption('userEditTimeGrace', '999999').then((value) => {
      old.grace = value;
    });
  });

  after(() => {
    cy.kunena_setOption('userEditTimeGrace', old.grace === undefined ? null : old.grace);
  });

  it('saves the configuration with the value at the end of the range', () => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_kunena&view=config');
    cy.get('#toolbar-apply button', { timeout: 15000 }).should('be.visible');
    // A new query for the click: the page of the configuration can draw its toolbar again after it is shown.
    cy.get('#toolbar-apply button').click();
    cy.get('joomla-alert').should('contain.text', 'saved');
    cy.task('queryDB', "SELECT params FROM #__extensions WHERE type = 'component' AND element = 'com_kunena'").then((rows) => {
      expect(JSON.parse(rows[0].params).userEditTimeGrace, 'the grace time').to.eq('86400');
    });
  });
});
