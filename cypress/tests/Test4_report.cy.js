describe('DEIA Survey - Report feature', function () {
    let contextName;

    function openReportPage() {
        cy.get('nav').contains('Statistics').click();
        cy.get('nav').contains('Reports').click();
        cy.contains('a', 'DEIA Survey Report').click();
        cy.contains('h1', 'DEIA Survey Report').should('be.visible');
    }

    function parseCsvLine(line) {
        const values = [];
        let value = '';
        let insideQuotes = false;

        for (let index = 0; index < line.length; index++) {
            const character = line[index];
            const nextCharacter = line[index + 1];

            if (character === '"' && insideQuotes && nextCharacter === '"') {
                value += '"';
                index++;
            } else if (character === '"') {
                insideQuotes = !insideQuotes;
            } else if (character === ',' && !insideQuotes) {
                values.push(value);
                value = '';
            } else {
                value += character;
            }
        }

        values.push(value);
        return values;
    }

    before(function () {
        contextName = Cypress.env('contextTitles').en === 'Journal of Public Knowledge'
            ? 'Journal'
            : 'Preprint Server';
    });

    afterEach(function () {
        cy.logout();
    });

    it('Site administrators can see both reports', function () {
        cy.login('admin', 'admin', 'publicknowledge');
        openReportPage();

        cy.contains('Please, select which report you want to generate').should('be.visible');
        cy.contains('#siteReportSection button', 'Generate Site Report').should('be.visible');
        cy.contains('#contextReportSection button', `Generate ${contextName} Report`).should('be.visible');
    });

    it('The site report should include question block headers', function () {
        cy.login('admin', 'admin', 'publicknowledge');
        openReportPage();

        let contentType;
        let contentDisposition;
        cy.intercept({
            method: 'POST',
            pathname: '**/stats/reports/report',
            query: { pluginName: 'deiaSurveyReportPlugin' },
        }, (request) => {
            request.continue((response) => {
                contentType = response.headers['content-type'];
                contentDisposition = response.headers['content-disposition'];
                response.headers['content-type'] = 'text/plain; charset=utf-8';
                response.headers['content-disposition'] = 'inline';
            });
        }).as('siteReport');

        cy.contains('button', 'Generate Site Report').click();
        cy.wait('@siteReport').then(({ response }) => {
            expect(contentType).to.match(/text\/(csv|comma-separated-values)/);
            expect(contentDisposition).to.contain('site-deia-report');

            const lines = response.body
                .replace(/^\uFEFF/, '')
                .trim()
                .split(/\r?\n/);
            const blockHeader = parseCsvLine(lines[0]);
            const questionHeader = parseCsvLine(lines[1]);
            const optionHeader = parseCsvLine(lines[2]);

            expect(blockHeader[0]).to.be.oneOf(['Journal Name', 'Preprint Server Name']);
            expect(blockHeader).to.include('SciELO Questions');
            expect(questionHeader).to.include('Gender');
            expect(optionHeader).to.include('Woman');
            expect(optionHeader).to.include('Man');
            expect(optionHeader).to.include('Non-binary or gender diverse');
        });
    });

    it('Context managers can see and configure the context report', function () {
        cy.login('dbarnes', null, 'publicknowledge');
        openReportPage();

        cy.contains('Please, select which report you want to generate').should('not.exist');
        cy.get('#siteReportSection').should('not.exist');
        cy.get('#contextReportSection').within(() => {
            cy.contains('button', `Generate ${contextName} Report`).should('be.visible');
            cy.get('input[name="contextReportType"][value="context"]').should('be.checked');
            cy.get('input[name="contextReportType"][value="contextDetailed"]').check();
            cy.get('input[name="includeFreeText"]').should('not.be.checked').check();
        });
    });
});
