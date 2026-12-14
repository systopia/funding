# Usage

## Framework and Funding Case Types

The funding extension provides a general framework. How a funding case proceeds in detail is defined by the *funding case type* that is selected for a funding program. A funding case type defines in particular:

* the statuses and actions of applications and funding cases,
* the application form,
* the types of cost items and resources items,
* the report form of the clearing,
* which tasks are created.

From the approval on, the workflow is largely the same for all funding case types: Drawdowns and clearings use the same statuses and actions. A funding case type can adjust only some details:

* whether the amount approved is updated automatically when the amount eligible of an application changes,
* whether a clearing can be accepted as a whole without reviewing each item,
* whether the final drawdown, which is created when a clearing is finished, is accepted automatically,
* which cost items and resources items are part of the clearing.

Funding case types are implemented in code, see [Necessary Adjustments](../administration/necessary-adjustments.md). The funding case type itself is usually created by an organization-specific extension, e.g. as a managed entity. The funding extension currently contains funding case types of these organizations: Arbeit und Leben (AuL), Arbeitskreis deutscher Bildungsstätten (AdB), Bürgerstiftung Hamburg (BSH), and Deutscher Volkshochschul-Verband (DVV).

!!! note
    The rest of this chapter uses the funding case type *Sonstige Aktivität* (AVK1) as an example. Statuses, actions, and forms can differ for other funding case types.

## Phases of a Funding Case

The workflow that a funding case goes through is visualized in a simplified version by the following diagram:

![](../img/funding-phases-en.png){ width="500" }

The process can be divided into three phases: the application phase, the drawdown phase and the clearing process. There are different tasks and possible actions for applicants and reviewers during those phases.

The phases might overlap each other despite being depicted separately in the diagram.
Drawdowns can be submitted during the execution of the funding activity and proofs for the clearing draft can be uploaded before the drawdown phase is finished. Consider for example a funding activity that consists of a series of workshops. Then it is possible to withdraw money and upload a proof over how the money was used for every workshop separately.

**Important**
The funding framework is still under development. The implementation of the clearing phase is currently a work in progress. Some of the depicted functionalities in this phase do not exist yet.
