import '../support/commands.js';

// Only the DEIA invitation is relevant to the contributor email assertions.
function assignReviewerWithoutEmail(name) {
    const modal = '[data-cy="active-modal"]';
    cy.get(modal).contains('button', 'Add Reviewer').click();
    cy.waitJQuery();
    cy.get('.listPanel--selectReviewer .pkpSearch__input', {timeout: 20000}).type(name, {delay: 0});
    cy.contains('Select ' + name).click();
    cy.waitJQuery();
    cy.get(modal + ' #reviewerFormFooter input[name="skipEmail"]').check().should('be.checked');
    cy.get(modal).contains('button', 'Add Reviewer').click();
    cy.contains(name + ' was assigned to review');
    cy.waitJQuery();
}

function answerDefaultQuestions() {
    cy.contains('label', 'Woman').within(() => {
        cy.get('input').check();
    });
    cy.contains('label', 'Black').within(() => {
        cy.get('input').check();
    });
    cy.contains('label', 'South America').within(() => {
        cy.get('input').check();
    });

    cy.contains('button', 'Save').click();
}

function assertResponsesOfExternalAuthor(authorEmail) {
    cy.contains('Showing data associated with the e-mail address: ' + authorEmail);

    cy.contains('Woman');
    cy.contains('Black');
    cy.contains('South America');

    cy.contains('You can check your data at any time by visiting this same address');
    cy.contains('By creating a new account in the system with this same e-mail address, your data will automatically be associated with the new account');
}

function assertResponsesOfRegisteredUser() {
    cy.contains('a', 'DEIA Survey').click();
    cy.get('input[name="deiaDataConsent"][value=1]').should('be.checked');
    
    cy.contains('label', 'Woman').within(() => {
        cy.get('input').should('be.checked');
    });
    cy.contains('label', 'Black').within(() => {
        cy.get('input').should('be.checked');
    });
    cy.contains('label', 'South America').within(() => {
        cy.get('input').should('be.checked');
    });
}

function beginSubmission(submissionData) {
    cy.get('input[name="locale"][value="en"]').click();
    cy.setTinyMceContent('startSubmission-title-control', submissionData.title);
    
    if (Cypress.env('contextTitles').en == 'Journal of Public Knowledge') {
        cy.get('input[name="sectionId"][value="1"]').click();
    }
    
    cy.get('input[name="submissionRequirements"]').check();
    cy.get('input[name="privacyConsent"]').check();
    cy.contains('button', 'Begin Submission').click();
}

function detailsStep(submissionData) {
    cy.setTinyMceContent('titleAbstract-abstract-control-en', submissionData.abstract);
    submissionData.keywords.forEach(keyword => {
        cy.get('#titleAbstract-keywords-control-en').type(keyword, {delay: 0});
        cy.waitJQuery();
        cy.get('#titleAbstract-keywords-control-en').type('{enter}', {delay: 0});
    });
    cy.contains('button', 'Continue').click();
}

function contributorsStep(submissionData) {
    submissionData.contributors.forEach(authorData => {
        cy.contains('button', 'Add Contributor').click();
        cy.get('input[name="givenName-en"]').type(authorData.given, {delay: 0});
        cy.get('input[name="familyName-en"]').type(authorData.family, {delay: 0});
        cy.get('input[name="email"]').type(authorData.email, {delay: 0});
        cy.get('select[name="country"]').select(authorData.country);
        
        cy.get('[role=dialog]').find('button:contains("Save")').click();
        cy.waitJQuery();
    });

    cy.contains('button', 'Continue').click();
}

function createNewSubmission(submissionData) {
    cy.get('nav').contains('Start A New Submission').click();
    beginSubmission(submissionData);
    detailsStep(submissionData);
    
    if (Cypress.env('contextTitles').en == 'Journal of Public Knowledge') {
        cy.uploadSubmissionFiles([{
            'file': 'dummy.pdf',
            'fileName': 'dummy.pdf',
            'mimeType': 'application/pdf',
            'genre': 'Article Text'
        }]);
    } else if (Cypress.env('contextTitles').en == 'Public Knowledge Preprint Server') {
        cy.addSubmissionGalleys([{
            'file': 'dummy.pdf',
            'fileName': 'dummy.pdf',
            'mimeType': 'application/pdf',
            'genre': 'Preprint Text'
        }]);
    }

    cy.contains('button', 'Continue').click();
    contributorsStep(submissionData);
    cy.contains('button', 'Continue').click();
    cy.waitJQuery();

    cy.get('button:contains("Submit")').click();
    cy.waitJQuery();
    cy.get('div[role="dialog"] button:contains("Submit")').click();
    cy.get('h1:contains("Submission complete")');
}

describe('DEIA Survey - External contributors data collecting', function() {
    let firstSubmissionData;
    let secondSubmissionData;

    it('Associates external responses only after the registered author confirms the email', function () {
        const questionnaireLink = '.text-view a[href*="/deiaQuestionnaire?"]';

        firstSubmissionData = {
            title: "Test scenarios to automobile vehicles",
			abstract: 'Description of test scenarios for cars, motorcycles and other vehicles',
			keywords: ['plugin', 'testing'],
            contributors: [
                {
                    'given': 'Susanna',
                    'family': 'Almeida',
                    'email': 'susy.almeida@outlook.com',
                    'country': 'Brazil'
                }
            ]
		};

        secondSubmissionData = {
            title: "Advancements in tests of automobile vehicles",
			abstract: 'New improvements on tests of cars, motorcycles and other vehicles',
			keywords: ['plugin', 'testing'],
            contributors: [
                {
                    'given': 'Susanna',
                    'family': 'Almeida',
                    'email': 'susy.almeida@outlook.com',
                    'country': 'Brazil'
                }
            ]
		};

        // Create and accept a submission with an external contributor.
        cy.logout();
        cy.login('ckwantes', null, 'publicknowledge');

        cy.contains('a', 'DEIA Survey').click();
        cy.get('input[name="deiaDataConsent"][value=0]').click();
        cy.get('#deiaSurveyForm .submitFormButton').click();
        cy.waitJQuery();
        cy.get('nav').contains('My Submissions as Author').click();
        cy.get('nav').contains('Active submissions').click();

        createNewSubmission(firstSubmissionData);

        if (Cypress.env('contextTitles').en == 'Journal of Public Knowledge') {
            cy.logout();
            cy.findSubmissionAsEditor('dbarnes', null, 'Kwantes');
            cy.clickDecision('Send for Review');
            cy.contains('button', 'Skip this email').click();
            cy.contains('button', 'Record Decision').click();
            cy.get('a.pkpButton').contains('View Submission').click();
            assignReviewerWithoutEmail('Julie Janssen');

            cy.clickDecision('Accept Submission');
            cy.recordDecisionAcceptSubmission(['Catherine Kwantes'], [], []);
        }

        // Access email to collect data from contributors without registration.
        cy.visit(Cypress.env('mailpitUrl') || 'http://localhost:8025');
        
        cy.get('b:contains("Request for DEIA data collection")').should('have.length', 1);
        cy.contains('b', 'Request for DEIA data collection')
            .parent().parent().parent()
            .within((node) => {
                cy.contains('susy.almeida@outlook.com');
            });
        cy.get('b:contains("Request for DEIA data collection")').click();

        cy.get('#nav-tab button:contains("Text")').click();

        cy.contains('In order to improve our publication, we collect DEIA (Diversity, Equity, Inclusion, and Accessibility) data from the authors of our submissions through an online questionnaire');
        cy.get('.text-view')
            .should('contain.text', 'You can fill in the questionnaire at the following address:')
            .and('not.contain.text', 'ORCID');
        cy.get('.text-view a[href*="/deiaQuestionnaire/orcidAuthorize"]').should('not.exist');
        cy.get(questionnaireLink).should('have.length', 1).and('have.attr', 'href').then((href) => {
            cy.visit(href, {log: false});
        });

        cy.assertDefaultQuestionsDisplay('questionnairePage', 'susy.almeida@outlook.com');

        cy.url().then(url => {
            cy.visit(url + 'breakToken');
        });
        cy.location('pathname').should('match', /\/user\/authorizationDenied$/);
        cy.contains('Access denied.').should('be.visible');
        cy.get('#deiaSurveyForm').should('not.exist');

        // Contributor without registration answers DEIA survey.
        cy.visit(Cypress.env('mailpitUrl') || 'http://localhost:8025');
        cy.get('b:contains("Request for DEIA data collection")').click();

        cy.get('#nav-tab button:contains("Text")').click();
        cy.get(questionnaireLink).should('have.attr', 'href').then((href) => {
            cy.visit(href, {log: false});
        });

        answerDefaultQuestions();

        cy.contains('Thanks for answering our DEIA Survey');
        cy.contains('a', 'Check my answers').click();

        assertResponsesOfExternalAuthor('susy.almeida@outlook.com');

        cy.logout();

        // New submission is created and accepted with same contributor.
        cy.login('ckwantes', null, 'publicknowledge');
        
        createNewSubmission(secondSubmissionData);
        
        if (Cypress.env('contextTitles').en == 'Journal of Public Knowledge') {
            cy.logout();
            cy.findSubmissionAsEditor('dbarnes', null, 'Kwantes');

            cy.clickDecision('Send for Review');
            cy.contains('button', 'Skip this email').click();
            cy.contains('button', 'Record Decision').click();
            cy.get('a.pkpButton').contains('View Submission').click();
            assignReviewerWithoutEmail('Julie Janssen');
            
            cy.clickDecision('Accept Submission');
            cy.recordDecisionAcceptSubmission(['Catherine Kwantes'], [], []);
        }

        // E-mail for DEIA data collection is not sent again.
        cy.visit(Cypress.env('mailpitUrl') || 'http://localhost:8025');
        cy.get('b:contains("Request for DEIA data collection")').should('have.length', 1);

        // Contributor without registration deletes his own DEIA data.
        cy.visit(Cypress.env('mailpitUrl') || 'http://localhost:8025');
        cy.get('b:contains("Request for DEIA data collection")').click();

        cy.get('#nav-tab button:contains("Text")').click();
        cy.get(questionnaireLink).should('have.attr', 'href').then((href) => {
            cy.visit(href, {log: false});
        });

        cy.contains('a', 'Delete my data').click();

        cy.contains('DEIA data deletion');
        cy.contains('Are you sure you want to delete your data? This action cannot be undone.');
        cy.contains('Delete my data').click();

        cy.contains('Your data has been deleted');

        cy.logout();

        // Editor reaccepts/posts new submission.
        cy.findSubmissionAsEditor('dbarnes', null, 'Kwantes');

        if (Cypress.env('contextTitles').en == 'Journal of Public Knowledge') {
            cy.clickDecision('Cancel Copyediting');
            cy.contains('button', 'Skip this email').click();
            cy.contains('button', 'Record Decision').click();
            cy.get('a.pkpButton').contains('View Submission').click();
            
            cy.clickDecision('Accept Submission');
            cy.recordDecisionAcceptSubmission(['Catherine Kwantes'], [], []);
        }

        if (Cypress.env('contextTitles').en == 'Public Knowledge Preprint Server') {
            cy.get('button:contains("Post the preprint")').click();
            cy.get('button:contains("Post"):visible').click();
            cy.get('div:contains("Are you sure you want to post this?")');
            cy.get('[id^="publish"] button:contains("Post")').click();
        }

        // Contributor answers DEIA survey on new submission.
        cy.visit(Cypress.env('mailpitUrl') || 'http://localhost:8025');
        cy.get('b:contains("Request for DEIA data collection")').eq(0).click();

        cy.get('#nav-tab button:contains("Text")').click();
        cy.get(questionnaireLink).should('have.attr', 'href').then((href) => {
            cy.visit(href, {log: false});
        });

        answerDefaultQuestions();
        cy.contains('Thanks for answering our DEIA Survey');

        // Register the contributor and confirm ownership before associating responses.
        cy.logout();
        cy.register({
            'username': 'susyalmeida',
            'givenName': 'Susanna',
            'familyName': 'Almeida',
            'email': 'susy.almeida@outlook.com',
            'affiliation': 'Universidade Federal de Santa Catarina',
            'country': 'Brazil'
        });

        cy.contains('a', 'Edit My Profile').click();
        cy.contains('a', 'DEIA Survey').click();

        cy.get('input[name="deiaDataConsent"][value=1]').should('not.be.checked');
        cy.contains('label', 'Woman').find('input').should('not.be.checked');

        // Request proof of email ownership and follow the actual message link.
        cy.get('#deiaEmailValidationForm').contains('button', 'Request association').click();
        cy.contains('We sent a link to your email.').should('be.visible');
        const mailpitUrl = Cypress.env('mailpitUrl') || 'http://localhost:8025';
        cy.request({
            url: mailpitUrl + '/api/v1/search',
            qs: {query: 'to:susy.almeida@outlook.com subject:"Confirm the association"'},
            log: false
        }).then(({body}) => {
            expect(body.messages).to.have.length(1);
            return cy.request({url: mailpitUrl + '/api/v1/message/' + body.messages[0].ID, log: false});
        }).then(({body}) => {
            const email = new DOMParser().parseFromString(body.HTML, 'text/html');
            const confirmationLink = email.querySelector('a[href*="deiaAssociation"]');
            expect(confirmationLink, 'email association link').not.to.equal(null);
            cy.visit(confirmationLink.getAttribute('href'), {log: false});
        });

        // Opening the link displays a confirmation; association happens on submit.
        cy.contains('button', 'Confirm and associate responses').click();
        cy.contains('Previous DEIA Survey responses have been associated with your account.').should('be.visible');
        cy.visit('/index.php/publicknowledge/en/user/profile');
        assertResponsesOfRegisteredUser();
    });
});
