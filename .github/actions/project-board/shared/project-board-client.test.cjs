'use strict';

const assert = require('node:assert/strict');
const test = require('node:test');
const {loadConfiguredProject} = require('./project-board-client.cjs');

for (const ownerType of ['Organization', 'User']) {
    test(`loads an explicit project owned by a ${ownerType}`, async () => {
        const project = {id: `project-${ownerType}`, title: 'Fixture', fields: {nodes: []}};
        const requests = [];
        const github = {graphql: async (query, variables) => {
            assert.match(query, /^query/);
            requests.push(variables);

            if (query.includes('organization(login:') && query.includes('user(login:')) {
                const missing = ownerType === 'Organization' ? 'user' : 'organization';
                const present = ownerType === 'Organization' ? 'organization' : 'user';
                throw Object.assign(new Error(`Could not resolve ${missing}`), {
                    errors: [{type: 'NOT_FOUND', path: [missing]}],
                    data: {[missing]: null, [present]: {projectV2: project}},
                });
            }

            assert.match(query, /repositoryOwner\(login: \$owner\)/);
            assert.match(query, /\.\.\. on ProjectV2Owner/);

            return {repositoryOwner: {__typename: ownerType, projectV2: project}};
        }};

        assert.equal(await loadConfiguredProject(github, 'fixture-owner', '12'), project);
        assert.deepEqual(requests, [{owner: 'fixture-owner', number: 12}]);
    });
}

for (const repositoryOwner of [null, {projectV2: null}]) {
    test(`returns null for an unavailable owner or project: ${JSON.stringify(repositoryOwner)}`, async () => {
        const github = {graphql: async (query) => {
            assert.match(query, /^query/);
            return {repositoryOwner};
        }};

        assert.equal(await loadConfiguredProject(github, 'fixture-owner', 12), null);
    });
}

for (const partial of [false, true]) {
    test(`preserves a real API error, partial data=${partial}`, async () => {
        const error = Object.assign(new Error('Project access denied'), {
            errors: [{type: 'FORBIDDEN'}],
            data: partial ? {repositoryOwner: {projectV2: {id: 'partial-project'}}} : undefined,
        });
        let requests = 0;
        const github = {graphql: async (query) => {
            assert.match(query, /^query/);
            requests++;
            throw error;
        }};

        await assert.rejects(loadConfiguredProject(github, 'fixture-owner', 12), (actual) => actual === error);
        assert.equal(requests, 1);
    });
}

test('preserves the default organization project lookup without a number', async () => {
    const project = {id: 'default-project'};
    let requests = 0;
    const github = {graphql: async (query, variables) => {
        assert.match(query, /^query/);
        assert.match(query, /organization\(login: \$owner\)/);
        assert.match(query, /projectsV2\(first: 1/);
        assert.deepEqual(variables, {owner: 'php-fast-forward'});
        requests++;
        return {organization: {projectsV2: {nodes: [project]}}};
    }};

    assert.equal(await loadConfiguredProject(github, 'php-fast-forward', ''), project);
    assert.equal(requests, 1);
});

test('does not query without an eligible owner and project', async () => {
    const github = {graphql: async () => { assert.fail('Unexpected API request'); }};

    assert.equal(await loadConfiguredProject(github, '', 12), null);
    assert.equal(await loadConfiguredProject(github, 'other-owner', ''), null);
});
