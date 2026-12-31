# Desk for Paymenter

A contact page, a page for reports of abuse, and one place for your team. Desk finds the server a report is about by itself, asks the customer with a deadline, and tells the person who reported it how it ended. Notes, labels and things to do stand on the page of every customer. By Bloxent, part of Zrzur.

<!-- cover -->
![Desk for Paymenter: every report finds its server, and its end](art/cover.png)
<!-- /cover -->

**For everybody who writes to you**

- **A contact page.** Topics to choose from, files, your address, phone and hours. Customers who are signed in get a ticket. Everybody else gets a case they follow by a link, without an account.
- **A page for reports.** Phishing, harmful software, attacks, unwanted email, copyright, personal data and more. Each topic says what helps you to know. No name is needed if you allow that.
- **An end for every report.** Who reported something reads what came of it: removed, switched off, nothing against the rules, not with you.
- With our extension [Answers](https://github.com/bloxent/paymenter-answers), your own pages are offered while somebody writes. With [Chat](https://github.com/bloxent/paymenter-chat), the chat is one press away.

**For the customer a report is about**

- The question stands on top of their dashboard and of the service it is about, with the time they have to answer.
- They never read who reported it, and the person who reported it never reads who they are.
- When something is paused, they read why, whether a person or the program did it, and how to object. For 180 days they can write again, and it comes back to you.

**For your team**

- **The server is found by itself.** From a link, a domain or an address with its port, also written as `hxxps://bad[.]example`. Desk looks at the servers of [Bridge](https://github.com/bloxent/paymenter-bridge), the addresses of [Machines](https://github.com/bloxent/paymenter-machines), the names of [Domains](https://github.com/bloxent/paymenter-domains), what other extensions wrote down for a service, and asks the DNS. When several fit, you choose. Nobody is told before you say so.
- **A letter with a deadline.** Ready to send, in the language of the customer. If you want, the service is paused by itself when no answer comes.
- **A pause that holds.** A paid bill does not wake a service that a case holds. If two cases hold it, both have to let it go.
- **Ten reports, one case.** Reports about the same address join, and one answer goes to all of them.
- **Links in reports cannot be pressed,** so nobody of you opens a dangerous page by accident.
- **Beside every customer, ticket and service:** notes, pinned ones first, labels, open cases, and what is to do. Labels can come by themselves: paid more than an amount, customer for so many days, bills that are late.
- **To do.** With a day, a person, and again every week, month or year. In the morning everybody gets by email what is due.
- **The year.** How many came, how they ended, how long it took, how often the program paused by itself. As a table to save.
- `security.txt`, the place where people look who found a hole in your shop.

<!-- pictures -->
## In pictures

### The report, and the server it is about

Desk found the service by its name, joined two reports, and shows what your team knows about the customer.

![The page of the team with the list, a report and the facts about server and customer](art/case.webp)

### A page for reports

Eight topics, each says what helps you to know. Nobody has to give a name if you allow that.

![The page for reports with topics and what happens then](art/report.webp)

### Ask the customer, with a deadline

The letter is ready. If no answer comes, the service is paused by itself, if you want that.

![A letter to the customer with the hours to answer](art/letter.webp)

### What the customer sees

The question, the time that is left, and never who reported it.

![The page of the customer with the question and a field for the answer](art/asked.webp)

### A contact page

Customers get a ticket, everybody else a case they follow by a link.

![The contact page with topics, address and hours](art/contact.webp)

### Beside every customer

Notes, labels, open cases and what is to do, on the page of the person, of a ticket and of a service.

![Notes and labels of the team on top of the page of a customer](art/beside.webp)

### What is to do

With a day and a person, and again every week, month or year.

![The list of things to do](art/todo.webp)

### The year in numbers

What came, how it ended and how long it took. As a table to save.

![Numbers of the year and a table by topic](art/year.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install desk` on the command line. By hand:
<!-- /way -->

1. Upload the file under *Extensions*, or unpack it into `extensions/Others/BloxentDesk`.
2. Turn on **Desk**. The pages are at `/contact` and `/report`, and Contact stands in the menu.
3. Fill in your address, phone and hours in its settings, and the email that hears of every new case.
4. Helpers need the rights *Read cases and reports*, *Answer cases* and *Notes and labels on customers* in their role.

Tried with Paymenter 1.6.3.

## Reports from programs

Turn on *Take reports from programs* in the settings. Then a program sends:

    curl https://shop.example.com/report/send \
      -H 'Content-Type: application/json' \
      -d '{"kind": "attack", "about": "203.0.113.7:22", "text": "4000 tries in 30 minutes, from 02:10 UTC", "email": "noc@example.org"}'

The answer holds the number of the case and the link to follow it. `kind` is one of `phishing`, `malware`, `attack`, `spam`, `copyright`, `person`, `illegal`, `rest`. Thirty in an hour from one address are taken.

## Good to know

- Desk helps you to handle reports in order. It is no legal advice. Which rules hold for you, and whether you have to report to an authority, you have to ask somebody who knows the law where you are.
- Notes about a customer are data about that person. With [Guard](https://github.com/bloxent/paymenter-guard) they are part of what somebody can download about themselves, and are deleted with the account. Write them so that the person may read them.
- An address is only found if something in your shop knows it. Without Bridge, Machines or Domains, Desk looks at what stands in the properties of a service and in the DNS. You can always search by number, name or email.
- A site behind a protection service leads to the address of that service, not to yours. Then only its name finds it.
- Pausing asks the extension of the product to do it. A product without a server is only marked as paused.
- The clock of Paymenter has to run, as it does for renewals. It looks at deadlines every five minutes, sends the list in the morning and deletes finished cases after the days you set.
- Files may be pictures, PDF, text, logs and emails, up to five of 5 MB. Only the side they belong to and your team can open them.
- Five messages in an hour from one address are taken. The captcha of Paymenter is used when you have turned it on.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
