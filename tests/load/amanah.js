// NFR-02 load test (Week 8): the public donation page, the donors list and the dashboard of one
// load-test charity. Target: p95 < 300 ms at 200 requests/second (on production-like hosting).
//
// 1. sail artisan loadtest:seed      (500k donations; once)
// 2. sail artisan loadtest:cookie    (logged-in session for the dashboard pages)
// 3. docker run --rm --network host --user "$(id -u):$(id -g)" -v "$PWD":/app -w /app grafana/k6 run tests/load/amanah.js
//    (--user: the cookie file is readable only by your own account)
//
// Options (-e NAME=value): DOMAIN (lvh.me), CHARITY (load-01), CAMPAIGN (first campaign id of
// that charity), RATE (requests/second per page, 5), DURATION (30s), SCHEME (http).
import http from 'k6/http';
import { check } from 'k6';

const scheme = __ENV.SCHEME || 'http';
const base = `${scheme}://${__ENV.CHARITY || 'load-01'}.${__ENV.DOMAIN || 'lvh.me'}`;
const rate = Number(__ENV.RATE || 5);
const duration = __ENV.DURATION || '30s';

// Written by `sail artisan loadtest:cookie`: "name=value" of the session cookie.
const cookie = open('../../storage/app/private/loadtest/cookie.txt').trim();

function scenario(exec) {
    return {
        executor: 'constant-arrival-rate',
        exec,
        rate,
        timeUnit: '1s',
        duration,
        preAllocatedVUs: Math.max(5, rate * 2),
        maxVUs: Math.max(20, rate * 10),
    };
}

export const options = {
    scenarios: {
        donation_page: scenario('donationPage'),
        donors_list: scenario('donorsList'),
        dashboard: scenario('dashboard'),
    },
    thresholds: {
        'http_req_duration{scenario:donation_page}': ['p(95)<300'],
        'http_req_duration{scenario:donors_list}': ['p(95)<300'],
        'http_req_duration{scenario:dashboard}': ['p(95)<300'],
        http_req_failed: ['rate<0.01'],
    },
    summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'max'],
};

export function setup() {
    // Find the charity's first published campaign on its public home, unless one was given.
    if (__ENV.CAMPAIGN) {
        return { campaign: __ENV.CAMPAIGN };
    }
    const home = http.get(`${base}/`);
    const match = home.body.match(/\/donate\/(\d+)/);
    if (!match) {
        throw new Error(`No campaign link found on ${base}/ — run sail artisan loadtest:seed first.`);
    }

    return { campaign: match[1] };
}

// Dashboard pages must not be followed to the login page: a redirect means the cookie expired.
const signedIn = { headers: { Cookie: cookie }, redirects: 0 };

export function donationPage(data) {
    const res = http.get(`${base}/donate/${data.campaign}`);
    check(res, { 'donation page 200': (r) => r.status === 200 });
}

export function donorsList() {
    const res = http.get(`${base}/donors`, signedIn);
    check(res, { 'donors 200 (signed in)': (r) => r.status === 200 });
}

export function dashboard() {
    const res = http.get(`${base}/dashboard`, signedIn);
    check(res, { 'dashboard 200 (signed in)': (r) => r.status === 200 });
}
