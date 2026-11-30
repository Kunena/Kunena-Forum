// With "Show Avatar on Category View" off, the lists of topics of Agora show no avatars of the last posters: the pane of the topics
// of the layout set Chat and the latest activity of the layout set App showed them (the other lists of topics follow the option).
describe('Kunena Agora: the avatars of the lists of topics with the option off', () => {
  const params = () => `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const old = {};
  const layoutSet = (name) => cy.then(() => {
    const text = old.params;

    cy.writeFile(params(), /^layoutSet=.*$/m.test(text) ? text.replace(/^layoutSet=.*$/m, `layoutSet="${name}"`) : `${text.trimEnd()}\nlayoutSet="${name}"\n`);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value ?? null;
    });
    cy.kunena_setOption('avatarOnCategory', '0').then((value) => {
      old.avatar = value ?? null;
    });
    cy.readFile(params()).then((text) => {
      old.params = text;
    });
  });

  after(() => {
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('avatarOnCategory', old.avatar);
    cy.kunena_setOption('template', old.template);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  it('shows no avatars in the pane of the topics of Chat', () => {
    layoutSet('chat');
    cy.request('/index.php?option=com_kunena&view=topic&catid=3&id=9').its('body').then((body) => {
      expect(body, 'the pane of the topics').to.contain('agora-chat-topics');
      expect(body, 'an avatar in the pane').not.to.contain('agora-chat-topic-avatar');
    });
  });

  it('shows no avatars in the latest activity of App', () => {
    layoutSet('app');
    cy.request('/index.php?option=com_kunena&view=category&layout=list').its('body').then((body) => {
      expect(body, 'the latest activity').to.contain('agora-home-activity');
      expect(body, 'an avatar in the activity').not.to.contain('agora-home-avatar');
    });
  });
});
