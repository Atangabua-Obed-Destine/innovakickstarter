"""Monthly cost of AWS Lambda vs an always-on EC2 server, with the Sanaga teaching price list (af-south-1).
These are teaching prices, close to real ones: check the AWS Lambda pricing page before you quote a client."""

REQUEST_PRICE_PER_MILLION = 0.26    # US$ per 1 million requests
GB_SECOND_PRICE = 0.0000216         # US$ per GB-second (x86)
FREE_REQUESTS = 1_000_000           # free requests every month
FREE_GB_SECONDS = 400_000           # free GB-seconds every month


def gb_seconds(invocations, memory_mb, avg_duration_ms):
    """Compute used in a month: invocations x memory in GB x duration in seconds.
    1 GB = 1024 MB here, as in Lambda's pricing. Example: 10 runs of 2048 MB for 3 seconds = 10 x 2 x 3 = 60 GB-seconds."""
    # TODO
    raise NotImplementedError("gb_seconds")


def monthly_cost(invocations, memory_mb, avg_duration_ms, free_tier=True):
    """US$ for one month = request charge + compute charge.
    With free_tier=True, take the free requests and free GB-seconds away first (a charge is never below 0).
    Round the result to 2 decimals."""
    # TODO
    raise NotImplementedError("monthly_cost")


def ec2_monthly_cost(hourly_usd, hours=730):
    """US$ for a server that runs `hours` hours in the month (730 = always on). Round to 2 decimals."""
    # TODO
    raise NotImplementedError("ec2_monthly_cost")
