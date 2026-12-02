import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = 'http://127.0.0.1:8000';

export const options = {
  vus: 5,
  duration: '30s',
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<1500'],
  },
};

export default function () {
  const pages = [
    '/',
    '/studio',
    '/booking',
    '/check-status',
  ];

  for (const page of pages) {
    const response = http.get(`${BASE_URL}${page}`);

    check(response, {
      [`${page} status 200`]: (r) => r.status === 200,
    });

    sleep(1);
  }
}