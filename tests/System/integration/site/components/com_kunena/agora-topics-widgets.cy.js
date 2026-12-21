// Agora showed who is online and the statistics only on the index of the forum, not under Recent Topics and its lists. Two options
// of the template (Features tab) show them there now, both No by default: "Who is online under the lists of topics"
// (topicsWhoIsOnline) and "Statistics under the lists of topics" (topicsStatistics). Each one hides only its own block, and the
// layout Dense puts them under its columns, not in the side column of the filters.
describe('Kunena Agora: who is online and the statistics under the lists of topics', () => {
  const params = () => `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const url = '/index.php?option=com_kunena&view=topics&layout=default';
  const old = {};

  // The params.ini of the start with the given options: null removes the line, so the option has its default.
  const setParams = (options) => {
    let text = old.params;

    Object.entries(options).forEach(([name, value]) => {
      const line = new RegExp(`^${name}=.*\\n?`, 'm');

      text = text.replace(line, '');

      if (value !== null) {
        text = `${text.trimEnd()}\n${name}="${value}"\n`;
      }
    });

    cy.writeFile(params(), text);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  };

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value ?? null;
    });
    cy.kunena_setOption('showWhoIsOnline', '1').then((value) => {
      old.showWhoIsOnline = value ?? null;
    });
    cy.kunena_setOption('showStats', '1').then((value) => {
      old.showStats = value ?? null;
    });
    cy.readFile(params()).then((text) => {
      old.params = text;
    });
  });

  after(() => {
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('showStats', old.showStats);
    cy.kunena_setOption('showWhoIsOnline', old.showWhoIsOnline);
    cy.kunena_setOption('template', old.template);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  it('shows neither by default', () => {
    setParams({ layoutSet: 'default', topicsWhoIsOnline: null, topicsStatistics: null });
    cy.request(url).its('body').then((body) => {
      expect(String(body), 'who is online').not.to.contain('id="kwho"');
      expect(String(body), 'the statistics').not.to.contain('agora-wstats');
      expect(String(body), 'no empty block').not.to.contain('agora-topics-widgets');
    });
  });

  it('shows who is online and then the statistics when both are on', () => {
    setParams({ layoutSet: 'default', topicsWhoIsOnline: '1', topicsStatistics: '1' });
    cy.request(url).its('body').then((body) => {
      const html = String(body);

      expect(html, 'who is online').to.contain('id="kwho"');
      expect(html, 'the statistics').to.contain('agora-wstats');
      expect(html.indexOf('id="kwho"'), 'who is online before the statistics').to.be.lessThan(html.indexOf('agora-wstats'));
      expect(html.indexOf('class="agora-topics-widgets"'), 'both in the block with the space above').to.be.lessThan(html.indexOf('id="kwho"'));
    });
  });

  it('hides only who is online', () => {
    setParams({ layoutSet: 'default', topicsWhoIsOnline: '0', topicsStatistics: '1' });
    cy.request(url).its('body').then((body) => {
      expect(String(body), 'the statistics').to.contain('agora-wstats');
      expect(String(body), 'who is online').not.to.contain('id="kwho"');
      expect(String(body), 'the space above the statistics alone').to.contain('class="agora-topics-widgets"');
    });
  });

  it('hides only the statistics', () => {
    setParams({ layoutSet: 'default', topicsWhoIsOnline: '1', topicsStatistics: '0' });
    cy.request(url).its('body').then((body) => {
      expect(String(body), 'who is online').to.contain('id="kwho"');
      expect(String(body), 'the statistics').not.to.contain('agora-wstats');
    });
  });

  it('hides both', () => {
    setParams({ layoutSet: 'default', topicsWhoIsOnline: '0', topicsStatistics: '0' });
    cy.request(url).its('body').then((body) => {
      expect(String(body), 'who is online').not.to.contain('id="kwho"');
      expect(String(body), 'the statistics').not.to.contain('agora-wstats');
      expect(String(body), 'no empty block').not.to.contain('agora-topics-widgets');
    });
  });

  it('puts both under the columns of the layout Dense', () => {
    setParams({ layoutSet: 'dense', topicsWhoIsOnline: '1', topicsStatistics: '1' });
    cy.request(url).its('body').then((body) => {
      const html = String(body);
      const side = html.indexOf('</aside>', html.indexOf('agora-list-filters-side'));

      expect(html, 'the filters of the layout').to.contain('agora-list-filters-side');
      expect(html, 'who is online').to.contain('id="kwho"');
      expect(html, 'the statistics').to.contain('agora-wstats');
      expect(html.indexOf('id="kwho"'), 'who is online after the side column').to.be.greaterThan(side);
      expect(html.indexOf('agora-wstats'), 'the statistics after the side column').to.be.greaterThan(side);
    });
  });
});
