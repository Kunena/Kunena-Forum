// The form of a reply offers the icons of the topic to a user who may edit the topic, as the forms of a new topic and of an edit
// do: they are the icons of the set of the category. The reply did not set the icon set, so it looked for the icons in a folder
// which does not exist, the list was empty, and the field was not shown.
describe('Kunena topic icons: the form of a reply', () => {
  const base = '/index.php?option=com_kunena';

  it('offers the icons of the category to a moderator', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.request(`${base}&view=topic&layout=reply&catid=3&id=9`).its('body').should('include', 'id="kpost-topicIcons"');
  });
});
