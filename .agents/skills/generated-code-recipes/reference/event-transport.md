### 1. Event transport — authored in a Process node

**One way for every domain event: announce, lay into the queue after success, fetch, react.** A Domain event is announced only by an **Event ◇ node** of a Process (`mode: async`). After a successful answer the caller lays the Domain events of the answer into the queue; a worker fetches them and hands each to the generated router of the domain, which calls the **event handler** — a stub whose body is the reaction. Nobody reacts to an event inside the run that announced it: there is no internal event system, the reaction of the own domain runs only over the queue. Aggregate life-cycle events (`EventScope::Internal`, collected by every command handler with `$this->result()->addEvent($event, EventScope::Internal)`) stay in the answer and never go to the queue. Note `getEvents(?EventScope)` is **context-keyed** (`array<string, array<int, object>>`), so flatten it before iterating: `array_merge(...array_values($response->getEvents(EventScope::Domain)))`.

```
Event ◇ node → answer (EventScope::Domain) → PublishDomainEvents → queue, topic <Domain>EventRouter::TOPIC
   → worker: ReadDomainEventEnvelope → <Domain>::events() = <Domain>EventRouter
   → <Event>Handler (your body: call a door) → its answer → PublishDomainEvents again (chain)
```

What the build generates for it (never edit, except the handler body):

- **The event class** `{BC}/Process/{Process}/Event/<Event>.php` (hermetic) implements `JardisSupport\Contract\Kernel\DomainEventInterface` (`jardissupport/contracts` ≥ 2.23): `eventName()` = `{domain}.{bc}.{process}.{event}` in kebab case (e.g. `ecommerce.sales.order-invoice-union-alert.subject-removal-alerted`), `eventId()`, `occurredAt()`, `payload()` = the business fields only.
- **The event handler** `{BC}/Process/{Process}/Event/Handler/<Event>Handler.php`, one per Event ◇ node — a stub, created once and never overwritten (header-aware merge; the `@node-id` of the event node ties it to its node; a `v{N}/` variant is allowed). Row 9 of the table in `generated-code-extend` §10.
- **The router** `<Domain>/<Domain>EventRouter.php` (hermetic, only when the domain has at least one Event ◇ node), reached through `<Domain>::events()`: `public const TOPIC = '{domain}.events'` (one topic per domain), `__invoke(DomainEventEnvelope $envelope): DomainResponseInterface` — event name → event class (built from the envelope's `data`, `eventId`, `occurredAt`) → handler, both through the kernel seam; an unknown name answers **404** (`AnswerNotFound`), no exception. The router holds no logic; it converts the envelope's `tenant` once into the tenant type of the handler.
- The domain facade registers nothing at the kernel; there is no router per aggregate.

**The handler body — the one place of the reaction.** The handler `extends <Domain>Context`, has no constructor and takes the event (in a world with a login also the tenant of the request that announced it). Its body calls a door from `domain` on — of the own BC or of a foreign BC of the own domain — through the kernel seam, and returns that door's answer: the events that door announces travel on (chain). It runs as the system user: hand the `tenant` on as it stands (never cast it), give the `user` of the door the empty value of its type (`''`, or `0` for an integer), leave the groups unset; the domain checks no right. **Visibility of what the handler creates (current state):** the handler runs without a session, and the body hands no access entries to the door (`accessEntries: []`), so a record created at a protected root gets no row in `acl_entries` and is visible only to roles with full view (an owner reads it, a member without full view gets 404 — even the member whose request started the chain). Who should see such a record is not decided yet. No own SQL, no connection, no foreign aggregate or repository — the rules of §10 row 9.

```php
// {BC}/Process/PlaceOrder/Event/Handler/OrderPlacedHandler.php — the frame is generated, the body is yours
final class OrderPlacedHandler extends ShopContext
{
    /**
     * @node-id n7
     */
    public function __invoke(OrderPlaced $event, string $tenant): DomainResponseInterface
    {
        return $this->handle(Billing::class)->process()->createInvoice(
            new CreateInvoice(orderNumber: $event->orderNumber, tenant: $tenant, user: ''),
        );
    }
}
```

A failed answer (`isSuccess()` false, e.g. the 404 of an unknown name or a 4xx of the door) leaves the event in the queue for a further attempt, at most `maxAttempts` times (`jardisadapter/messaging`, the database consumer records `last_error`). Renaming an event or deleting its Event ◇ node while the handler file still exists stops the build before the first write (`V-EVENT-HANDLER-ORPHAN`, the finding names the old and the new name): move the reaction into the new handler and delete the old file, or delete the file.

**What a node sees of the earlier nodes (workflow 5.2).** Nothing is handed on from node to node: a node that needs an earlier answer asks for it explicitly through the typed getter `$ctx-><node>()` of the generated `{Name}Context` (a nullable object over `latest()`: the `{Command}Response` of a call node, the `{Agg}Response` of a read, the object-value class or the scalar the node `gives`; `null` until the node ran) — the raw `$ctx->latest(NodeFqcn::class)?->data()` / `$ctx->all(NodeFqcn::class)` stay available, `$ctx->previous()` is only the node run last, which can be a node without data. The value of a call node is the command's typed reference value, e.g. `CreateCounterResponse` with the property `counterIdentifier` — read it by property: `$ctx->persistCounter()?->counterIdentifier ?? throw …`. A missing value must fail loud (`?? throw`), never read as a silent `null`. The node's `DomainResponse` and its `Internal` events are **not** forwarded by the default body (`MapResponseInto`: 2xx becomes `ok(<typed object>)`, 4xx a `reject`).

**How events leave a Process.** Only an **Event ◇ node** announces a Domain event (generated, no body to write). The node ends `NodeResult::route(Route::OnTrue)->withEvents(new <Event>(...))`: the events travel with the result, not in the data. The runner collects the events of all steps in execution order and reports them on the `ProcessOutcome` for a successful run only (a rejected result and a failed run report none); the generated handler adds each with `addEvent($event, EventScope::Domain)` and the **caller** lays them into the queue after the commit (`PublishDomainEvents`, below). The identity of the event is read from the earlier node explicitly through the typed context — `$ctx->persistHeartbeat()?->heartbeatSignalId ?? throw …` — because an event node routes without data (`gives: nothing`); what the process answers is the `gives` of the end node that ran (an end node with `gives: {kind: nothing, name}` answers with the process `@type` and `@outcome` only, `{"@type":"<processName>","@outcome":"<gives.name>"}`). **Event class name and FQCN:** the event-data class is `{Domain}\{BC}\Process\{Process}\Event\<ucfirst(node name)>` (the node class beside it is `<ucfirst(node name)>Node`) — a node named `invoicePaid` emits `…\Event\InvoicePaid`. The event handler and any hand code import exactly that FQCN. A project built before the PascalCase derivation carried the raw lowercase name (`…\Event\invoicePaid`): the next build rewrites the event under the new name, reports "FQCN geändert: Listener-Importe prüfen" as a build Hinweis, and **your `use …\Event\invoicePaid;` imports must be updated by hand** (grep the project for the old FQCN after that build).

A node's `data` holds business fields only: status, rejects and events are carried by the `NodeResult` itself (`reject(...)`, `withEvents(...)`), never by a key inside `data` — do not put events or a status into `data`. A node does not publish: announcing is the Event ◇ node's job, laying into the queue is the caller's.

**Life-cycle event payload identity (answer only, not the queue).** `<Agg>{ChildEntity}Added` events carry the affected child's business identifier (`<childIdentifier>`) when the child has a business key (the business-key resolution of Recipe 6, `reference/response-shapes-and-bulk-read.md`) — otherwise the internal PK (same rule as the Command response, see Recipe 6). Read the business key whenever you can; the internal PK is meaningful only inside the aggregate and changes on rebuild scenarios where data is reseeded.

**Laying into the queue (delivery code, `App/**`).** The step is `JardisSupport\Response\Handler\Event\PublishDomainEvents` (`jardissupport/response` ≥ 4.6): `__invoke(DomainResponseInterface $answer, ?MessagingServiceInterface $messaging, string $topic, ?string $tenant): void` — only for a successful answer, only `EventScope::Domain`, one envelope `{event, eventId, occurredAt, tenant, data}` per event; without messaging it does nothing, a failed publish is logged and does not change the answer. Every caller calls the same step: the HTTP door through `jardiscore/app` once `AppConfig::$domainEventTopic` is set to `<Domain>EventRouter::TOPIC` (`jardiscore/app` ^3.8; the App template from v1.56.0 sets it in `App\BuildHttpApp`), a console command and the worker by hand:

```php
// App/** — delivery code, no business logic
$answer = $shop->sales()->process()->placeOrder($dto);
(new PublishDomainEvents($kernel->logger()))($answer, $kernel->messaging(), ShopEventRouter::TOPIC, $tenant);
```

**Fetching (the worker).** The worker is a long-running service of the stack, one instance; the App template brings it from v1.56.0: `bin/console events:consume` (`App\Console\ConsumeEvents`, router found by `App\FindEventRouter`), supervised as the `worker` service (`WORKER_COMMAND=events:consume`; template README, section "Event worker"). The `database` transport needs `jardisadapter/messaging` ≥ 1.2.0 (a failed message is counted and the consumer goes on with the next; schema per driver in `resources/sql/{mysql,pgsql,sqlite}.sql`). Per message: `ReadDomainEventEnvelope` → `$shop->events()($envelope)` → the answer goes to `PublishDomainEvents` again (topic `ShopEventRouter::TOPIC`, tenant `$envelope->tenant()`), and `isSuccess()` decides whether the message counts as processed. The router and the handler are never constructed by hand — `<Domain>::events()` builds the router, the router builds the handler through the kernel seam.

**Another system.** A system that reads the queue subscribes to the topic itself. A call to a system that cannot read the queue is an External-Call node of a process (`{BC}/Service/`, Recipe 2), started from a handler body through that process's door — never a transport client in a handler.

- A throwing node ends the run as a technical failure: rollback, answer 500, the cause is logged once by the package (`generated-code-workflow-api` §7). A node does not catch an exception to route it; wrap `try/catch` inside the node only to turn a failure into a `reject` or a route.
