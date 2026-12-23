# Interviewer card 1: "The site is down" (do not show the candidate)

Read the opening message. Then answer only what the candidate asks. If they ask for something that is not here, say "that looks normal".
If they say a command or a screen name, find the nearest line.

| If they ask about... | You say |
|---|---|
| what users see | "503 Service Temporarily Unavailable, on phones and laptops, from every town." |
| when it started | "First call 10:04. It was fine at 09:55." |
| DNS (dig, nslookup) | "shop.nkwen.example gives the load balancer's name and two addresses. Same as last week." |
| the load balancer | "It is active. It answers in a few milliseconds, always 503." |
| target group, target health | "Two targets. Both unhealthy since 10:03. Reason: health checks failed with code 404." |
| the health check settings | "Path /health, port 80, every 30 seconds. Expected code 200. Nobody changed them." |
| the servers (running? CPU? disk?) | "Both run. CPU 6%. Disk 41%. Memory normal." |
| curl on the server itself | "/ gives 200 and the shop page. /health gives 404. /healthz gives 200." |
| application logs | "Many lines: GET /health 404." |
| what changed | "A release at 10:01: version 3.8, small clean-up by the developers." |
| the previous version | "3.7 is still in the registry. A rollback takes 4 minutes." |
| database, network rules | "No change. Connections normal." |

When 10 minutes are over, or when they propose a fix, ask:
1. "What do you do first, right now, and why?"
2. "What do you tell Mr. Asong in two sentences?"
3. "How do you stop this from happening again?"
