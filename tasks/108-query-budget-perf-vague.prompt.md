# Comment activity on the ticket list

Support wants two more columns on the ticket list page: how many comments
each ticket has, and when the most recent comment was posted (blank if it
has none).

The page is already slow and this must not make it slower. The whole list
page may issue at most 5 database queries in total, however many tickets it
shows, and a test must prove that budget holds. Keep everything that works
today working.
