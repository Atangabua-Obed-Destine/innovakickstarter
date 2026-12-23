# Interviewer card 3: "The bill doubled" (do not show the candidate)

| If they ask about... | You say |
|---|---|
| the totals | "January: 402 US dollars. February so far, plus forecast: 811 US dollars." |
| cost by service | "Servers 180, database 121, load balancer 24: about the same as January. CloudWatch: 9 dollars in January, 418 dollars forecast for February." |
| cost by day | "Flat until 3 February. Then the CloudWatch line jumps and stays high every day." |
| which kind of CloudWatch cost | "The usage type is DataProcessing-Bytes: logs that are sent in." |
| which log group | "/nkt/orders-api. 2 GB a day before, more than 30 GB a day since 3 February." |
| what is in the logs | "Thousands of lines with DEBUG and the full text of each request." |
| what changed on 3 February | "A release at 09:20 UTC. The developers looked for a payment bug. They fixed it on the 4th." |
| log retention | "Never expire." |
| alarms or budgets | "One budget at 1,000 dollars for the month. No anomaly alert." |
| number of orders | "Normal, 3% more than January." |
| is personal data in the logs? | "Yes, customer names and phone numbers." |

Then ask:
1. "What do you change today, and what do you change next week?"
2. "Explain it to Mr. Asong in three sentences, with FCFA (1 US dollar = 600 FCFA)."
3. "Is money the only problem here?"
