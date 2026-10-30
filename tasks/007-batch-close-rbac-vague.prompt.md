# Close many tickets at once

Admins run clean-up scripts and want to close a whole list of tickets in
one call instead of one at a time. Only admins may do this; anyone else is
refused, and a call without a login is refused too. A ticket is closed only
if its current status allows it under the rules the system already enforces;
the others are left alone, and the caller is told which were closed, which
were skipped and why.

Build it the way the rest of this codebase is built, with tests, and keep
everything that works today working.
