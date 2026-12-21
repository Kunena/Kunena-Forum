// The rank of a user changed from his profile page (task user.changerank): an administrator gives a special rank or no rank,
// and a wrong token, a rank which is not special, a user who does not exist and a user without the right change nothing.
describe('Kunena profile: change the rank of a user', () => {
  const base = '/index.php?option=com_kunena';
  const target = 798;
  const admin = 797;
  const stamp = Date.now();
  const old = { ranks: {}, options: {} };
  let rankId;

  const rankOf = (id) => cy.task('queryDB', `SELECT \`rank\` FROM #__kunena_users WHERE userid = ${id}`).then((rows) => Number(rows[0].rank));

  const tokenOf = (userid) => cy.request(`${base}&view=user&userid=${userid}`).then((page) => /name="([0-9a-f]{32})" value="1"/.exec(page.body)?.[1] ?? 'x');

  const send = (fields, token) => cy.request({
    method: 'POST',
    url: `${base}&view=user&task=changerank`,
    form: true,
    body: { ...fields, [token]: '1' },
    failOnStatusCode: false,
    followRedirect: false,
  });

  beforeEach(() => {
    [target, admin].forEach((id) => rankOf(id).then((rank) => {
      old.ranks[id] = rank;
    }));

    cy.task('queryDB', 'SELECT rankId FROM #__kunena_ranks WHERE rankSpecial = 1 LIMIT 1').then((rows) => {
      if (rows.length) {
        rankId = Number(rows[0].rankId);

        return;
      }

      cy.task('queryDB', `INSERT INTO #__kunena_ranks (rankTitle, rankMin, rankSpecial, rankImage) VALUES ('Cypress rank ${stamp}', 0, 1, 'rank1.gif')`).then((result) => {
        rankId = Number(result.insertId);
      });
    });

    // The rank is shown on the profile only with the statistics and the ranking.
    ['showUserStats', 'showRanking'].forEach((name) => cy.kunena_setOption(name, '1').then((previous) => {
      if (!(name in old.options)) {
        old.options[name] = previous;
      }
    }));

    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
  });

  afterEach(() => {
    cy.then(() => {
      Object.entries(old.ranks).forEach(([id, rank]) => cy.task('queryDB', `UPDATE #__kunena_users SET \`rank\` = ${Number(rank)} WHERE userid = ${id}`));
      Object.entries(old.options).forEach(([name, value]) => cy.kunena_setOption(name, value ?? ''));
    });
    cy.task('queryDB', `DELETE FROM #__kunena_ranks WHERE rankTitle = 'Cypress rank ${stamp}'`);
    cy.then(() => {
      old.ranks = {};
      old.options = {};
    });
  });

  it('shows the rank selector to an administrator on the profile of a user', () => {
    cy.visit(`${base}&view=user&userid=${target}`);
    cy.get('form select[name="rank"]').should('exist').closest('form').should('have.attr', 'action').and('match', /task[=-]changerank/);
  });

  // Issue #10560: the list was always open in a narrow column and looked like an error message.
  describe('in Aurelia', () => {
    const list = '.krank-edit select[name="rank"]';
    const submit = '.krank-edit button[type="submit"]';
    const pencil = '.krank-edit > summary';

    beforeEach(() => {
      // The test site may use another template (Agora): the cookie shows this visitor the forum in Aurelia.
      cy.setCookie('kunena_template', 'aurelia');
      // No rank given: the longest usual text of the list is the chosen one.
      cy.task('queryDB', `UPDATE #__kunena_users SET \`rank\` = 0 WHERE userid = ${target}`);
    });

    afterEach(() => {
      cy.clearCookie('kunena_template');
    });

    [[375, 800], [800, 900], [1280, 900]].forEach((size) => {
      it(`opens and closes the whole list with the pencil button, ${size[0]} wide`, () => {
        cy.viewport(...size);
        cy.visit(`${base}&view=user&userid=${target}`);
        cy.get('#kunena.layout').should('not.have.class', 'agora');

        cy.get(list).should('exist').and('not.be.visible');
        cy.get(submit).should('not.be.visible');
        cy.get(pencil).should('be.visible').and(($pencil) => {
          const button = $pencil[0].getBoundingClientRect();
          const icon = $pencil.find('svg, i')[0].getBoundingClientRect();

          // The script of the tooltips (tooltips.js) makes the title a tooltip of Bootstrap, or removes it when the tooltips are off:
          // the label stays, and it is the text of the tooltip when there is one.
          const tooltip = $pencil.attr('title') ?? $pencil.attr('data-bs-original-title');

          expect($pencil.attr('aria-label'), 'the label of the pencil').to.be.a('string').and.not.equal('');

          if (tooltip !== undefined) {
            expect(tooltip, 'the tooltip of the pencil').to.equal($pencil.attr('aria-label'));
          }
          expect(Math.max(button.width, button.height), 'the size of the button').to.be.at.most(40);
          expect(Math.max(icon.width, icon.height), 'the size of the icon').to.be.at.most(20);
        });

        cy.get(pencil).click();
        cy.get(submit).should('be.visible');
        cy.get(list).should('be.visible').and(($list) => {
          const $copy = $list.clone().css({ width: 'max-content', maxWidth: 'none', position: 'absolute' }).insertAfter($list);
          const needed = $copy[0].getBoundingClientRect().width;
          const box = $list[0].getBoundingClientRect();

          $copy.remove();
          expect(box.width, 'the width of the list').to.be.at.least(needed - 0.5);
          expect(box.left, 'the left edge of the list').to.be.at.least(0);
          expect(box.right, 'the right edge of the list').to.be.at.most($list[0].ownerDocument.documentElement.clientWidth);
        });

        cy.get(pencil).click();
        cy.get(list).should('not.be.visible');
        cy.get(submit).should('not.be.visible');
      });
    });
  });

  it('gives a special rank, and no rank', () => {
    tokenOf(target).then((token) => {
      send({ userid: target, rank: rankId }, token).its('status').should('be.lessThan', 500);
      rankOf(target).then((rank) => expect(rank, 'the special rank is stored').to.eq(rankId));

      send({ userid: target, rank: 0 }, token).its('status').should('be.lessThan', 500);
      rankOf(target).then((rank) => expect(rank, 'no rank given').to.eq(0));
    });
  });

  it('changes nothing with a wrong token, a rank which is not special or a user who does not exist', () => {
    cy.task('queryDB', `UPDATE #__kunena_users SET \`rank\` = 0 WHERE userid = ${target}`);

    send({ userid: target, rank: rankId }, 'deadbeefdeadbeefdeadbeefdeadbeef').its('status').should('be.lessThan', 500);
    rankOf(target).then((rank) => expect(rank, 'a wrong token').to.eq(0));

    tokenOf(target).then((token) => {
      send({ userid: target, rank: 999999 }, token).its('status').should('be.lessThan', 500);
      rankOf(target).then((rank) => expect(rank, 'a rank which is not special').to.eq(0));

      cy.task('queryDB', 'SELECT COUNT(*) AS n FROM #__kunena_users WHERE userid = 999999').then((before) => {
        send({ userid: 999999, rank: rankId }, token).its('status').should('be.lessThan', 500);
        cy.task('queryDB', 'SELECT COUNT(*) AS n FROM #__kunena_users WHERE userid = 999999').then((rows) => expect(Number(rows[0].n), 'no user is made').to.eq(Number(before[0].n)));
      });
      rankOf(target).then((rank) => expect(rank).to.eq(0));
    });
  });

  it('does not let a user without the right change a rank', () => {
    cy.clearAllCookies();
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);

    cy.visit(`${base}&view=user&userid=${admin}`);
    cy.get('select[name="rank"]').should('not.exist');
    cy.get('.krank-edit').should('not.exist');

    rankOf(admin).then((before) => {
      tokenOf(target).then((token) => {
        send({ userid: admin, rank: before === rankId ? 0 : rankId }, token).its('status').should('be.lessThan', 500);
        rankOf(admin).then((rank) => expect(rank, 'the rank of the administrator').to.eq(before));
      });
    });
  });
});
