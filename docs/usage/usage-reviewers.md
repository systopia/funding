# Usage for Reviewers

This chapter describes the typical usage of the funding framework for people who review the applications and drawdowns.

The actions described below are grouped into the various [phases](./usage.md#phases-of-a-funding-case) that a funding case can go through.

The funding extension creates a new menu entry **Funding** whitin CiviCRM. All actions and links that are relevant for reviewers can be found there.

## Lists

### List of Funding Cases

A list of all [funding cases](../naming-conventions.md#funding-cases) can be found at **Funding > Funding Cases**. The list can be filtered and offers a basic overview.

![](../img/funding_case_list.png)

Opening a case leads to an overview of basic information about that case, including a list of applications that belong to it and a button to [approve](./usage-reviewers.md#approve-a-funding-case) the funding case.

### List of Funding Applications

Apart from the list of applications that are related to a specific funding case, it is also possible to get an overview over all applications. This can be found at **Funding > Applications**.

![](../img/funding_application_list.png)

Opening a funding application leads to an overview of all information that were submitted by the applicant.

### List of Tasks

The funding extension can create tasks automatically whenever a reviewer needs to act, for example to review an application, a drawdown, or a clearing, or to approve a funding case. Tasks are completed or cancelled automatically as soon as the corresponding step is done or no longer necessary. Which tasks are created depends on the funding case type.

* **Funding > My Tasks** lists the open tasks that are assigned to the person currently logged into CiviCRM or not assigned to anyone, and for which this person has the required permission.
* **Funding > Tasks (Pending)** lists all open tasks of the funding cases the person can access, independent of the assignee.

Tasks are stored as activities of the types *Funding Application Task*, *Funding Case Task*, *Funding Drawdown Task*, and *Funding Clearing Task*.

## Application Phase

The main task for reviewers during the application phase is to review applications and approve or reject funding cases.

The funding extension provides two different types of reviews: A content review and a calculative review. They can be performed by the same or different persons. An application can be approved and get the status *eligible* when both the content review and calculative review are passed.

### Review an Application

Open a funding application. On the left side, it is possible to assign a person to do the calculative or content review:

![](../img/assign-reviewer.png){ width=350 }

Only contacts with the appropriate permissions can be selected as reviewers.

For contacts with the correct permission and if the application is in an appropriate [state](./application-states.md), there appears a button on the right side of the page to start the review:

![](../img/review-start.png){ width=300 }

As soon as a review is started, different actions become available. The list of available actions depends on the [state](./application-states.md) that the application currently has.

![](../img/review-pending.png){ width=300 }

Depending on the funding case type, a content review task and a calculative review task can be created when an application gets into a status that requires a review. If a reviewer is assigned, the task is assigned to this reviewer. The task is completed as soon as the result of the corresponding review is set. The tasks are listed at **Funding > My Tasks**.

### Comments

It is possible to add comments to an application. Comments can be internal or external.

![](../img/reviewer-comment.png){ width=400 }

Internal comments are only visible in the history tab of the application within CiviCRM. External comments are visible in the history tab in CiviCRM as well as in the history view of the funding portal. Applicants can only see external comments. Both types of comments are stored as activity.

### History of an Application

The history of a funding application contains all status changes of this application as well as internal and external comments.

![](../img/civicrm-application-history.png){ width=400 }

### Approve a Funding Case

When a funding case gets approved, a transfer contract is created and the drawdown phase begins, i.e. applicants can start requesting pay-outs. As long as there is no transfer contract, no drawdowns are possible.

A funding case can be approved in the funding case view, which can be accessed via **Funding > Funding Cases**. Only funding cases with the following properties can be approved:

* At least one associated application has the status *eligible*.
* All associated applications have the status *eligible*, *withdrawn*, or *rejected*, i.e. they are no longer in the editing or review phase.

## Drawdown Phase

Once a funding case has been approved, applicants can request money by creating drawdowns.

### Lists of Drawdowns

The drawdowns of a funding case are listed in the funding case view. All drawdowns of all funding cases that you have access to are listed at **Funding > Drawdowns**. Both lists provide the actions **Accept**, **Reject**, and **Download Document**.

Depending on the funding case type, a task is created for every new drawdown, see [List of Tasks](#list-of-tasks).

### Accept or Reject a Drawdown

A drawdown has one of the statuses *New* or *Accepted*.

* **Accept** sets the status to *Accepted* and creates the payment instruction. If the amount of the drawdown is negative, a payback claim is created instead. The document can be downloaded with the action **Download Document**. The templates are configured per funding case type, see [Manage Document Templates](../administration/funding-programs.md#manage-document-templates).
* **Reject** deletes the drawdown.

!!! warning
    There is no status *Rejected*. A rejected drawdown is deleted and no longer visible in any list.

These actions require the permission **Review: drawdown**, see [Initial Funding Case Permissions](../administration/user-permissions.md#initial-funding-case-permissions).

### Create a Drawdown as Reviewer

Reviewers with the permission **Review: drawdown create** can create drawdowns themselves:

1. Go to **Funding > Funding Cases** and select one or more funding cases.
2. Choose the action **Create drawdown**.
3. Enter the amount either as percentage of the amount approved or as exact amount.

If the amount exceeds the amount that is still available, it is reduced accordingly. The drawdown is created with the status *New* and has to be accepted like any other drawdown.

### Limits

* The sum of all drawdowns of a funding case cannot exceed the amount approved. Drawdowns with the status *New* count as well.
* When the clearing of a funding case is finished, no further drawdowns can be created, except the final drawdown, which requires the permission **Review: finish case**.

### Requests to Change the Amount Approved

After the approval, applicants can request a higher or lower amount approved for a funding case. In CiviCRM these requests are called *Funding Amount Approved Change Requests*, in the portal *Higher/Lesser Amount Requests*.

The requests are listed at **Funding > Funding Amount Approved Change Requests** and in the funding case view. The list shows the funding case, the funding program, the recipient, the amount requested, the amount approved, the comment of the applicant, and the status.

Requests with the status *New* can be decided with these actions, also for several requests at once:

* **Approve**: The amount requested becomes the new amount approved of the funding case. Status *Approved*.
* **Approve with change**: Enter a different amount approved (greater than 0). Status *Approved partial*.
* **Reject**: The amount approved remains unchanged. Status *Rejected*.

When a request is approved, the amount approved of the funding case is updated and the transfer contract is created again.

Deciding on requests requires the permission **Review: application content** or **Review: application calculative**, and the funding case must be approved.

### Drawdown Controlling

**Funding > Drawdown Controlling** shows an overview per recipient and funding program: the amount approved, the sum of all drawdowns, of the accepted drawdowns, and of the open drawdowns, as well as the withdrawable funds. The withdrawable funds are the amount approved minus the accepted drawdowns.

### Funding Program Controlling

**Funding > Funding Program Controlling** shows an overview per funding program:

* the budget,
* the amount eligible, i.e. the sum of the amounts requested of eligible applications,
* the amount approved,
* the amount available, i.e. the budget minus the amount approved,
* the sum of the accepted drawdowns,
* the amounts cleared and admitted in the clearing.

## Clearing Process

### Applications

The grant report for an application can be accessed from the application overview, if it exists. The clearing process starts once the application has been approved so applicants can already record expenses etc. during the project phase. Given the appropriate permissions, reviewers can approve, partly approve or reject expenses. 

### Funding cases

The funding case is subject to an overall clearing statement which can result in additional payment or reclaim of funds from the applicant. A corresponding document (to be configured for each funding case type) can be created to formally communicate the result to the applicant.
