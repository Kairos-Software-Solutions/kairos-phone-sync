# Kairos Phone Sync

Gives phones their email and calendar through one Exchange ActiveSync account, the kind every Android
phone and iPhone already knows how to add. Email comes from an IMAP server and events from a CalDAV
server. Kairos runs it for Kairos Mail.

It is based on **Z-Push®**, from the [Z-Hub project](https://github.com/Z-Hub/Z-Push), and starts from
its commit `d2da6ff6`. The authors of Z-Push didn't make this version and don't endorse it. For
anything other than this version, please go to them.

## What is different

Each change is a commit after `d2da6ff6`: `git log -p d2da6ff6..`. In the code, `Kairos:` marks why.

- A new email ends the phone's wait at once.
- Syncing an email never changes the calendar, because anyone can send a forged cancellation. The
  person's own answer to an invitation does.
- The calendar server sends invitations and answers. The phone's copy of the same email isn't sent.
- An edit on a phone keeps the answers guests already gave.
- Phones are offered ActiveSync up to 14.1. On 16 one changed day of a repeating event got lost.
- An email to many people keeps its DKIM signature: no line is longer than 998 characters.
- A server that is down no longer looks like a wrong password.
- No rules for people's phones and no way to erase one. The admin tools aren't in the image.
- A phone belongs to the person who signs in, whatever user the request names. Every command needs a
  password.
- One person can have 10 requests at once and 20 phones. The oldest phone is forgotten after that.
- An email too large or too complicated to work with arrives as a short one that says so. The limits
  are at the top of `mimeDecode.php`.
- The log has one line for each request: who, which command, the result and how long it took. It never
  has anything from an email or event.

There are no contacts, tasks or notes.

## Running it

    docker build -f docker/Dockerfile -t kairos-phone-sync .

It listens on port 9000 and answers only `/Microsoft-Server-ActiveSync`. Put something in front of it
that does HTTPS and lets a request wait for 30 minutes.

| Variable | |
| --- | --- |
| `MAIL_SERVER` | The mail server's name, as on its certificate. Needed |
| `CALENDAR_SERVER` | Where the calendars are, such as `https://calendar.example.com/dav/calendars`. A person's own are under `/address/`. Needed |
| `CALENDAR_NAME` | The name of the main calendar. `default` |
| `MAIL_READ_PORT`, `MAIL_SEND_PORT` | `993` and `465`, always with TLS |
| `CLIENT_ADDRESS_HEADER` | The header in which the proxy says who is connecting, such as `X-Real-IP`. The calendar server gets the same header |
| `TIME_ZONE` | `UTC` |

People sign in with their address and password, which must be the same for both servers. The calendar
server is asked first, so it is the place to slow down guessing: phones are told to wait when it
answers 503. Every mailbox needs the folders Sent, Drafts and Trash.

`/state` holds what each phone already has. If you restore the calendars from a backup, empty it, or
phones miss changes without saying so.

## Licence

GNU Affero General Public License, version 3: see [LICENSE](LICENSE). If you change it and let people
use your version over a network, offer them its code. "Z-Push" is a trademark with
[rules of its own](TRADEMARKS). The image also holds two files of
[AWL](https://gitlab.com/davical-project/awl), under the LGPL version 3 or later.
