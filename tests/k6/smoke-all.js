import http from 'k6/http';
import { check } from 'k6';

const BASE_URL = 'http://127.0.0.1:8000';

export const options = {
  vus: 1,
  iterations: 1,
};

export default function () {
  const pages = [
    { name: 'home', path: '/' },
    { name: 'studio', path: '/studio' },
    { name: 'booking', path: '/booking' },
    { name: 'check-status', path: '/check-status' },
  ];

  for (const page of pages) {
    const response = http.get(`${BASE_URL}${page.path}`);

    check(response, {
      [`${page.name} status 200`]: (r) => r.status === 200,
      [`${page.name} response tidak kosong`]: (r) => r.body.length > 0,
    });
  }
}