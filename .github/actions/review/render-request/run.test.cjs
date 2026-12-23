'use strict';

const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const test = require('node:test');
const run = require('./run.cjs');

const action = readFileSync(`${__dirname}/action.yml`, 'utf8');
const forwarding = /^\s+(INPUT_PULL-REQUEST-NUMBER): \$\{\{ inputs\.pull-request-number \}\}$/m.exec(action);

for (const [eventName, explicit, inferred, expected] of [
    ['workflow_dispatch', '42', undefined, 42],
    ['workflow_call', '43', undefined, 43],
    ['pull_request_target', '', 44, 44],
    ['workflow_dispatch', '', undefined, undefined],
    ['pull_request_target', '45', 44, 45],
]) {
    test(`${eventName}: explicit=${explicit}, inferred=${inferred}`, async () => {
        const env = forwarding ? {[forwarding[1]]: explicit} : {};
        const outputs = {};
        const failures = [];
        const requested = [];
        const context = {
            eventName,
            repo: {owner: 'fixture', repo: 'package'},
            payload: inferred === undefined ? {} : {pull_request: {number: inferred}},
        };
        const github = {
            rest: {
                pulls: {
                    get: async ({owner, repo, pull_number}) => {
                        assert.equal(owner, 'fixture');
                        assert.equal(repo, 'package');
                        requested.push(pull_number);

                        return {data: {
                            number: pull_number,
                            title: 'Fixture change',
                            user: {login: 'fixture-author'},
                            base: {ref: 'main'},
                            head: {ref: 'fixture', sha: '1234567890'},
                            html_url: `https://example.invalid/pull/${pull_number}`,
                        }};
                    },
                    listFiles: Symbol('listFiles'),
                },
            },
            paginate: async (method, options) => {
                assert.equal(method, github.rest.pulls.listFiles);
                assert.equal(options.pull_number, expected);

                return [{filename: 'src/Fixture.php'}];
            },
        };
        const core = {
            getInput: (name) => env[`INPUT_${name.toUpperCase()}`] || '',
            setOutput: (name, value) => { outputs[name] = value; },
            setFailed: (message) => failures.push(message),
        };

        await run({github, context, core});

        if (expected === undefined) {
            assert.deepEqual(requested, []);
            assert.deepEqual(outputs, {});
            assert.deepEqual(failures, ['Unable to resolve a pull request number for the rigorous review workflow.']);
            return;
        }

        assert.deepEqual(failures, []);
        assert.deepEqual(requested, [expected]);
        assert.equal(outputs['pull-request-number'], String(expected));
        assert.match(outputs.comment, new RegExp(`PR: #${expected} — Fixture change`));
        assert.ok(outputs.summary.includes(`Pull request: [#${expected}](https://example.invalid/pull/${expected})`));
        assert.match(outputs.comment, /src\/Fixture\.php/);
        assert.match(outputs.summary, /Source behavior or orchestration changed/);
    });
}
