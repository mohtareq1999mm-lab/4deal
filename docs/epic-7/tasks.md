# Epic 7: Search and discovery

Source: ClickUp, space 4Deal, list "List" (folder hidden). Pulled 2026-12-20. 7 stories, 23 sub-tasks, all tagged `confirmed`, `p0`, wave 4 (E7-01 and E7-02 sprint-7, the others sprint-8). Assignees set 2026-12-20 by role, like Epic 5 and 6: BE and TEST sub-tasks to Mohamed Tareq and Eyad Osama, FE to Karim, UI to Esraa Mohamed, the epic and the seven stories to all four. The epic and stories are `in progress`; the sub-tasks are Open. ClickUp is up to date as of 2026-12-20: every description keeps the ClickUp text and adds the decisions and the GitHub ticket (spec #99, tickets #100 to #106).

Epic task: [Epic 7: Search and discovery](https://app.clickup.com/t/123nktk1172), priority high, tags `epic-7`, `wave-4`.

## Stories

| Story | ClickUp |
|---|---|
| E7-01 Search index | [123nktk118m](https://app.clickup.com/t/123nktk118m) |
| E7-02 Keyword search | [123nktk118n](https://app.clickup.com/t/123nktk118n) |
| E7-03 Filters | [123nktk118p](https://app.clickup.com/t/123nktk118p) |
| E7-04 Category page order | [123nktk118q](https://app.clickup.com/t/123nktk118q) |
| E7-05 Sorting | [123nktk118r](https://app.clickup.com/t/123nktk118r) |
| E7-06 Ad card | [123nktk118t](https://app.clickup.com/t/123nktk118t) |
| E7-07 Ad page | [123nktk118u](https://app.clickup.com/t/123nktk118u) |

## Sub-tasks

| Story | Sub-task | Status | ClickUp |
|---|---|---|---|
| E7-01 | E7-01-BE Indexing on ad events, full rebuild command, Docker setup | completed | [123nktk11em](https://app.clickup.com/t/123nktk11em) |
| E7-01 | E7-01-TEST Every state change updates the index; a rebuild returns the same results | completed | [123nktk11en](https://app.clickup.com/t/123nktk11en) |
| E7-02 | E7-02-BE Search endpoint, Arabic normalization settings, engine comparison on real data | completed | [123nktk11ep](https://app.clickup.com/t/123nktk11ep) |
| E7-02 | E7-02-FE Search box and results page | Open | [123nktk11eq](https://app.clickup.com/t/123nktk11eq) |
| E7-02 | E7-02-UI Search and results design | Open | [123nktk11er](https://app.clickup.com/t/123nktk11er) |
| E7-02 | E7-02-TEST Spelling variants such as احمد and أحمد, مدرسة and مدرسه, علي and على return the same ads | completed | [123nktk11et](https://app.clickup.com/t/123nktk11et) |
| E7-03 | E7-03-BE Filter definitions from the category fields, filtered queries | completed | [123nktk11eu](https://app.clickup.com/t/123nktk11eu) |
| E7-03 | E7-03-FE Filter panel built from the category's fields | Open | [123nktk11ev](https://app.clickup.com/t/123nktk11ev) |
| E7-03 | E7-03-UI Filter panel design | Open | [123nktk11ew](https://app.clickup.com/t/123nktk11ew) |
| E7-03 | E7-03-TEST Each field type filters correctly; combined filters; ads added before a new field existed | completed | [123nktk11ex](https://app.clickup.com/t/123nktk11ex) |
| E7-04 | E7-04-BE Ordering for category pages | completed | [123nktk11ey](https://app.clickup.com/t/123nktk11ey) |
| E7-04 | E7-04-FE Category page | Open | [123nktk11ez](https://app.clickup.com/t/123nktk11ez) |
| E7-04 | E7-04-TEST Pinned, queue and free ads appear in the right order; search ignores the queue | completed | [123nktk11f0](https://app.clickup.com/t/123nktk11f0) |
| E7-05 | E7-05-BE Sort options in the search engine, review counts on the ad | completed | [123nktk11f1](https://app.clickup.com/t/123nktk11f1) |
| E7-05 | E7-05-FE Sort control | Open | [123nktk11f2](https://app.clickup.com/t/123nktk11f2) |
| E7-05 | E7-05-TEST One 5-star review does not beat many good reviews; ties use the average | completed | [123nktk11f3](https://app.clickup.com/t/123nktk11f3) |
| E7-06 | E7-06-FE Ad card component | Open | [123nktk11f4](https://app.clickup.com/t/123nktk11f4) |
| E7-06 | E7-06-UI Card design in both languages | Open | [123nktk11f5](https://app.clickup.com/t/123nktk11f5) |
| E7-06 | E7-06-TEST Ads without a price or image; long Arabic titles | completed | [123nktk11f6](https://app.clickup.com/t/123nktk11f6) |
| E7-07 | E7-07-BE Ad page data without contact details for visitors | completed | [123nktk11f7](https://app.clickup.com/t/123nktk11f7) |
| E7-07 | E7-07-FE Ad page with server rendering | Open | [123nktk11f8](https://app.clickup.com/t/123nktk11f8) |
| E7-07 | E7-07-UI Ad page design | Open | [123nktk11f9](https://app.clickup.com/t/123nktk11f9) |
| E7-07 | E7-07-TEST Page content in both languages; contact absent from the page source for logged-out visitors | completed | [123nktk11fa](https://app.clickup.com/t/123nktk11fa) |
