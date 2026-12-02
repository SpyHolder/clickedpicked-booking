import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  vus: 5,
  duration: '30s',
};

export default function () {
  const response = http.get('http://127.0.0.1:8000/studio');

  check(response, {
    'halaman studio berhasil': (r) => r.status === 200,
  });

  sleep(1);
}