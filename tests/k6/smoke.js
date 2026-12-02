import http from 'k6/http';
import { check } from 'k6';

export const options = {
  vus: 1,
  iterations: 1,
};

export default function () {
  const response = http.get('http://127.0.0.1:8000/booking');

  check(response, {
    'status response 200': (r) => r.status === 200,
    'response tidak kosong': (r) => r.body.length > 0,
  });
}