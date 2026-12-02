"""Exercise the local Compose stack over HTTP and Mailpit's HTTP API."""

import argparse
import html
import json
import re
import secrets
import time
from datetime import datetime, timedelta, timezone
from http.cookiejar import CookieJar
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, HTTPRedirectHandler, ProxyHandler, Request, build_opener


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Client:
    def __init__(self, base):
        self.base = base.rstrip('/')
        self.opener = build_opener(ProxyHandler({}), HTTPCookieProcessor(CookieJar()), NoRedirect())

    def request(self, path, expected, fields=None, method=None):
        data = urlencode(fields, doseq=True).encode() if fields is not None else None
        try:
            response = self.opener.open(Request(self.base + path, data=data, method=method), timeout=10)
        except HTTPError as error:
            response = error
        with response:
            body = response.read().decode('utf-8')
            if response.status != expected:
                raise AssertionError(f'{path.split("?")[0]}: expected {expected}, got {response.status}\n{body[:1200]}')
            return body, response.headers

    def form(self, url, target, fields, expected=303):
        page, _ = self.request(url, 200)
        return self.request(target, expected, {**fields, '_csrf': field(page, '_csrf')})


def field(page, name):
    result = re.search(fr'name="{name}"\s+value="([^"]*)"', page)
    if result is None:
        raise AssertionError(f'No input named {name}')
    return html.unescape(result[1])


def eventually(probe, description, timeout=30):
    stop = time.monotonic() + timeout
    while time.monotonic() < stop:
        result = probe()
        if result:
            return result
        time.sleep(0.5)
    raise AssertionError(f'Timed out waiting for {description}')


def message_summaries(mail, address):
    body, _ = mail.request('/api/v1/messages', 200)
    return [m for m in json.loads(body)['messages'] if any(a['Address'] == address for a in m['To'])]


def find_token(mail, address, marker, action):
    for summary in message_summaries(mail, address):
        if marker not in summary['Subject']:
            continue
        body, _ = mail.request('/api/v1/message/' + summary['ID'], 200)
        message = json.loads(body)
        token = re.search(fr'/{action}\?token=([0-9a-f]{{64}})', message.get('Text', '') + message.get('HTML', ''))
        if token:
            return token[1]
    return None


def announce(moderator, title, category=1):
    fields = {'title': title, 'body': 'Демонстрационное сообщение для проверки портала сообщества.', 'category_id': category}
    _, headers = moderator.form('/moderator/announcements/new', '/moderator/announcements', fields)
    edit = headers['Location']
    announcement_id = int(edit.split('/')[-2])
    page, _ = moderator.request(edit, 200)
    fields.update({'version': field(page, 'version'), '_csrf': field(page, '_csrf')})
    return announcement_id, fields


def main(args):
    guest, player, other, moderator = (Client(args.app) for _ in range(4))
    mail = Client(args.mailpit)
    run = secrets.token_hex(4)
    address = f'player-{run}@example.test'
    other_address = f'other-{run}@example.test'
    password = secrets.token_urlsafe(24)

    health = json.loads(guest.request('/health', 200)[0])
    assert health == {'status': 'ok', 'database': 'ok', 'schema': 'ok'}, health
    assert 'Анонсы Dota 2' in guest.request('/', 200)[0]
    guest.request('/assets/site.css', 200)
    guest.request('/src/Http.php', 404)
    guest.request('/health', 405, {})
    guest.request('/register', 403, {'email': address})
    api_body, api_headers = guest.request('/api/announcements', 200)
    assert api_headers.get_content_type() == 'application/json' and 'Set-Cookie' not in api_headers
    assert isinstance(json.loads(api_body)['announcements'], list)
    head_body, head_headers = guest.request('/api/announcements', 200, method='HEAD')
    assert head_body == '' and head_headers.get_content_type() == 'application/json'
    error, allowed = guest.request('/api/announcements', 405, {})
    assert json.loads(error)['error'] and allowed['Allow'] == 'GET, HEAD'
    assert json.loads(guest.request('/api/announcements?page=0', 400)[0])['error']
    print('PASS 1 — готовность, HTML, изоляция исходников и CSRF', flush=True)

    for client, email in [(player, address), (other, other_address)]:
        client.form('/register', '/register', {'display_name': 'Участник проверки', 'email': email, 'password': password})
    guest.form('/register', '/register', {'display_name': 'Повтор участника', 'email': address.upper(), 'password': password}, 409)
    player.form('/account', '/account/subscriptions', {'category_ids[]': 1}, 403)
    player.request('/moderator/announcements', 403)
    for client, email in [(player, address), (other, other_address)]:
        token = eventually(lambda: find_token(mail, email, 'Подтверждение', 'confirm'), 'письма подтверждения')
        client.form('/confirm?token=' + token, '/confirm', {'token': token})
        client.request('/confirm?token=' + token, 410)
    player.form('/account', '/account/subscriptions', {'category_ids[]': 1})
    other.form('/account', '/account/subscriptions', {'category_ids[]': 2})
    print('PASS 2 — регистрация, права, одноразовое подтверждение и подписки', flush=True)

    moderator.form('/login', '/login', {'email': args.moderator, 'password': 'wrong-password'}, 422)
    moderator.form('/login', '/login', {'email': args.moderator, 'password': args.password})
    moderator.request('/account', 200, method='HEAD')
    assert 'Вход выполнен.' in moderator.request('/account', 200)[0]
    title = f'Демо {run}. Разбор обновления'
    announcement_id, fields = announce(moderator, title)
    detail = '/announcements/' + str(announcement_id)
    action = '/moderator/announcements/' + str(announcement_id)
    guest.request(detail, 404)
    moderator.request(action, 303, {**fields, 'action': 'publish'})
    assert title in guest.request(detail, 200)[0]
    assert title in guest.request('/api/announcements?category=updates', 200)[0]
    assert title not in guest.request('/api/announcements?category=tournaments', 200)[0]
    moderator.request(action, 409, {**fields, 'action': 'publish'})
    unsubscribe_token = eventually(lambda: find_token(mail, address, title, 'unsubscribe'), 'анонса в Mailpit')
    assert all(title not in m['Subject'] for m in message_summaries(mail, other_address))
    assert sum(title in m['Subject'] for m in message_summaries(mail, address)) == 1
    campaign = '/moderator/campaigns/' + str(announcement_id)
    assert address in moderator.request(campaign, 200)[0]
    player.request(campaign, 403)
    print('PASS 3 — публикация, фильтр, права модерации, один получатель и история', flush=True)

    unsubscribe_url = '/unsubscribe?token=' + unsubscribe_token
    guest.form(unsubscribe_url, '/unsubscribe', {'token': unsubscribe_token})
    guest.form(unsubscribe_url, '/unsubscribe', {'token': unsubscribe_token})
    assert not re.search(r'name="category_ids\[\]"\s+value="1"\s+checked', player.request('/account', 200)[0])
    print('PASS 4 — повторяемая отписка по ссылке', flush=True)

    title = f'Демо {run}. Встреча по расписанию'
    announcement_id, fields = announce(moderator, title)
    detail = '/announcements/' + str(announcement_id)
    due = (datetime.now(timezone.utc) + timedelta(minutes=1)).replace(second=0, microsecond=0)
    if (due - datetime.now(timezone.utc)).total_seconds() < 7:
        due += timedelta(minutes=1)
    moderator.request('/moderator/announcements/' + str(announcement_id), 303, {
        **fields, 'action': 'schedule', 'scheduled_at': due.strftime('%Y-%m-%dT%H:%M'),
    })
    guest.request(detail, 404)

    def visible():
        feed = json.loads(guest.request('/api/announcements', 200)[0])
        return any(int(item['id']) == announcement_id for item in feed['announcements'])

    eventually(visible, 'отложенной публикации', timeout=75)
    scheduled_campaign, _ = moderator.request('/moderator/campaigns/' + str(announcement_id), 200)
    assert 'не было подписчиков' in scheduled_campaign
    assert all(title not in m['Subject'] for m in message_summaries(mail, address))
    assert all(title not in m['Subject'] for m in message_summaries(mail, other_address))
    player.form('/account', '/logout', {})
    player.request('/account', 303)
    print('PASS 5 — расписание, отсутствие лишних писем и выход', flush=True)
    print(f'Проверка завершена. Анонсы {run}, кампания {campaign}.', flush=True)


if __name__ == '__main__':
    import os

    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--app', default='http://127.0.0.1:8081')
    parser.add_argument('--mailpit', default='http://127.0.0.1:8025')
    parser.add_argument('--moderator', default=os.environ.get('MODERATOR_EMAIL'))
    parser.add_argument('--password', default=os.environ.get('MODERATOR_PASSWORD'))
    options = parser.parse_args()
    if not options.moderator or not options.password:
        parser.error('Задайте MODERATOR_EMAIL и MODERATOR_PASSWORD.')
    main(options)
