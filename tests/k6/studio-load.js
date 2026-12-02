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
    http_req_duration: ['p(95)<1500'],
  },
};

export default function () {
  const response = http.get(`${BASE_URL}/studio`, {
    tags: {
      page: 'studio',
    },
  });

  check(response, {
    'status studio 200': (r) => r.status === 200,
    'response studio tidak kosong': (r) => r.body.length > 0,
  });

  sleep(1);
}