// Agora in a language which is read from right to left: the time of a message stood before its title (at the right), with the empty room behind it.
describe('Kunena Agora: a message from right to left', () => {
  let template;

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      template = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('template', template);
  });

  it('has the time at the end of the line of the title', () => {
    cy.viewport(1200, 900);
    cy.task('queryDB', 'SELECT id, category_id FROM #__kunena_topics WHERE hold = 0 AND moved_id = 0 ORDER BY id LIMIT 1').then(([topic]) => {
      cy.visit(`/index.php?option=com_kunena&view=topic&catid=${topic.category_id}&id=${topic.id}`);
    });

    const middle = (element) => element.getBoundingClientRect().left + element.getBoundingClientRect().width / 2;

    ['ltr', 'rtl'].forEach((direction) => {
      cy.document().then((page) => {
        page.documentElement.dir = direction;
      });
      cy.get('.row.message > .message-published').first().then(($message) => {
        const time = middle($message.find('> small.float-end')[0]);

        expect(direction === 'rtl' ? time < middle($message[0]) : time > middle($message[0]), `${direction}: at the end`).to.equal(true);
      });
    });
  });
});
