// The buttons, links and lists which say with an attribute what they do (media/kunena/core/js/actions.js): they had a script in an
// onclick="..." or a javascript: link, which a strict Content Security Policy stops.
describe('Kunena: the buttons and links without a script of their own', () => {
  const base = '/index.php?option=com_kunena';
  const admin = '/administrator/index.php?option=com_kunena';
  const inline = '[onclick], [onchange], [onsubmit], [onmousemove], a[href^="javascript:"]';
  let draftsBefore;

  before(() => {
    cy.kunena_setOption('enableDrafts', '1').then((old) => {
      draftsBefore = old;
    });
  });

  after(() => {
    cy.kunena_setOption('enableDrafts', draftsBefore ?? '0');
  });

  describe('on the site', () => {
    let draft;

    beforeEach(() => {
      cy.task('queryDB', "SELECT id FROM #__users WHERE username = 'ci-admin'").then((users) => cy.task(
        'queryDB',
        `INSERT INTO #__kunena_drafts (user_id, catid, parent_id, topic_id, message_id, subject, message, fields, created_time, modified_time) VALUES (${users[0].id}, 3, 0, 0, 0, 'Cypress action draft', 'The text.', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP())`,
      )).then((row) => {
        draft = row.insertId;
      });
      cy.doFrontendLogin();
    });

    it('asks before a draft is deleted: no keeps it, yes deletes it', () => {
      const drafts = () => cy.task('queryDB', `SELECT COUNT(*) AS n FROM #__kunena_drafts WHERE id = ${draft}`).then((rows) => Number(rows[0].n));
      const answers = [false, true];
      const asked = [];

      cy.on('window:confirm', (text) => {
        asked.push(text);

        return answers.shift();
      });
      cy.visit(`${base}&view=topic&layout=drafts`);
      cy.contains('tr', 'Cypress action draft').find('a[data-kunena-confirm]').click();
      cy.then(() => expect(asked).to.have.length(1));
      cy.then(() => drafts()).should('eq', 1);
      cy.contains('tr', 'Cypress action draft').find('a[data-kunena-confirm]').click();
      cy.contains('tr', 'Cypress action draft').should('not.exist');
      cy.then(() => drafts()).should('eq', 0);
    });

    it('sorts the user list by a click', () => {
      cy.visit(`${base}&view=user&layout=list`);
      cy.get('a[data-kunena-sort="posts"]').first().click();
      cy.get('#kuserlist-form input[name="filter_order"]').should('have.value', 'posts');
    });

    it('goes back with Cancel of the search', () => {
      cy.visit(`${base}&view=user&layout=list`);
      cy.visit(`${base}&view=search`);
      cy.get('[data-kunena-back]').click({ force: true });
      cy.get('#kuserlist-form').should('exist');
    });

    it('puts the focus in the subject of a new topic', () => {
      cy.visit(`${base}&view=topic&layout=create&catid=3`);
      cy.focused().should('have.attr', 'name', 'subject');
    });

    ['view=user&layout=list', 'view=search', 'view=credits', 'view=topic&layout=drafts', 'view=topic&layout=create&catid=3', 'view=announcement&layout=listing', 'view=user&layout=edit', 'view=category&layout=manage&catid=3'].forEach((page) => {
      it(`has no script in an attribute: ${page}`, () => {
        cy.visit(`${base}&${page}`);
        cy.get('#kunena').find(inline).should('not.exist');
      });
    });
  });

  describe('in the backend', () => {
    beforeEach(() => {
      cy.doAdministratorLogin();
    });

    it('shows the image of a rank which is chosen', () => {
      cy.visit(`${admin}&view=rank&layout=edit`);
      cy.get('#krank-image').should('have.attr', 'src');
      cy.get('#rankImage option').eq(1).invoke('val').then((image) => {
        cy.get('#rankImage').select(1, { force: true });
        cy.get('#krank-image').invoke('attr', 'src').should('include', image);
      });
    });

    ['templates', 'ranks', 'smilies', 'attachments', 'mailsqueues', 'logs', 'plugins', 'users', 'categories', 'config', 'cpanel', 'tools&layout=diagnostics', 'tools&layout=prunefiles', 'tools&layout=menu'].forEach((view) => {
      it(`has no script of Kunena in an attribute: ${view}`, () => {
        cy.visit(`${admin}&view=${view}`);
        cy.get('#content').then((content) => {
          // The boxes, the order of the rows and the pages are of Joomla.
          const found = content.find(inline).toArray().map((element) => element.outerHTML.slice(0, 200))
            .filter((html) => !/Joomla\.(isChecked|checkAll|tableOrdering|listItemTask|submitbutton|submitform)/.test(html));

          expect(found).to.deep.equal([]);
        });
      });
    });
  });
});
