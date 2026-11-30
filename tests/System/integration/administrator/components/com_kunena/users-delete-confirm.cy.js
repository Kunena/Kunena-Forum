// The buttons of the backend user list which delete (the accounts, the category subscriptions, the topic subscriptions) ask first,
// as the other deletes of the backend: one click deleted the accounts of Joomla, with their data of the forum, which cannot be
// undone.
describe('Kunena backend users: the deletes ask first', () => {
  it('asks before it deletes', () => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_kunena&view=users');

    ['users.remove', 'users.removecatsubscriptions', 'users.removetopicsubscriptions'].forEach((task) => {
      cy.get(`joomla-toolbar-button[task="${task}"]`).should('have.attr', 'confirm-message').and('not.be.empty');
    });
  });
});
