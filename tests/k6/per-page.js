import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = 'http://127.0.0.1:8000';

export const options = {
  stages: [
    { duration: '10s', target: 5 },
    { duration: '30s', target: 10 },
    { duration: '30s', target: 20 },
    { duration: '10s', target: 0 },
  ],

  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<10000'],
  },
};

export default function () {
  const responses = http.batch([
    ['GET', `${BASE_URL}/`, null, { tags: { page: 'home' } }],
    ['GET', `${BASE_URL}/studio`, null, { tags: { page: 'studio' } }],
    ['GET', `${BASE_URL}/booking`, null, { tags: { page: 'booking' } }],
    [
      'GET',
      `${BASE_URL}/check-status`,
      null,
      { tags: { page: 'check-status' } },
    ],
  ]);

  check(responses[0], {
    'home status 200': (r) => r.status === 200,
  });

  check(responses[1], {
    'studio status 200': (r) => r.status === 200,
  });

  check(responses[2], {
    'booking status 200': (r) => r.status === 200,
  });

  check(responses[3], {
    'check-status status 200': (r) => r.status === 200,
  });

  sleep(1);
}