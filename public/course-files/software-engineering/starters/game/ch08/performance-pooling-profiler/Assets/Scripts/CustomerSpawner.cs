using UnityEngine;
using UnityEngine.Pool;

// Brings customers to the free queue spots. Customers now come from a pool instead of
// Instantiate/Destroy, so a busy day creates no new objects and no garbage spikes.
public class CustomerSpawner : MonoBehaviour
{
    [SerializeField] private Customer customerPrefab;
    [SerializeField] private Transform[] queueSpots;
    [SerializeField] private ProductCrate[] crates;
    [SerializeField] private float patienceSeconds = 12f;
    [SerializeField] private DayController day;

    private ObjectPool<Customer> pool;
    private Customer[] waiting;   // waiting[i] is the customer at queueSpots[i], or null
    private float interval;
    private float timer;
    private bool open;

    private void Awake()
    {
        waiting = new Customer[queueSpots.Length];
        // TODO 1: create the pool. Use named arguments so each line says what it does:
        //   createFunc: make a new customer from the prefab (as a child of this spawner)
        //   actionOnGet: switch its GameObject ON;   actionOnRelease: switch it OFF
        //   actionOnDestroy: really Destroy it (only happens when the pool is full)
        //   collectionCheck: true, defaultCapacity: 3 (the queue), maxSize: 10
    }

    public void BeginDay(float spawnInterval)
    {
        ClearQueue();
        interval = spawnInterval;
        timer = 0f;
        open = true;
    }

    public void EndDay()
    {
        open = false;
        ClearQueue();
        // TODO 5 (after TODO 1-3): log pool.CountAll and pool.CountInactive here, then play a whole day.
    }

    private void Update()
    {
        if (!open)
        {
            return;
        }
        timer += Time.deltaTime;
        if (timer < interval)
        {
            return;
        }
        timer = 0f;
        SpawnAtFreeSpot();
    }

    private void SpawnAtFreeSpot()
    {
        for (int i = 0; i < queueSpots.Length; i++)
        {
            if (waiting[i] != null)
            {
                continue;
            }
            ProductCrate wanted = crates[Random.Range(0, crates.Length)];
            Customer customer = Instantiate(customerPrefab, transform);   // TODO 2: take one from the pool instead
            customer.transform.position = queueSpots[i].position;
            customer.Setup(wanted, patienceSeconds, this);
            waiting[i] = customer;
            return;
        }
    }

    // Each customer calls this when they leave, served or not.
    public void CustomerLeft(Customer customer, bool served)
    {
        // Give the customer back FIRST. Losing a heart can end the day, and ending the day
        // clears the queue: if this customer were still in 'waiting', it would be released twice.
        for (int i = 0; i < waiting.Length; i++)
        {
            if (waiting[i] == customer)
            {
                waiting[i] = null;
            }
        }
        // TODO 3a: give the customer back to the pool here (and do TODO 3b in Customer.cs).

        if (!served)
        {
            day.LoseHeart();
        }
    }

    private void ClearQueue()
    {
        for (int i = 0; i < waiting.Length; i++)
        {
            if (waiting[i] == null)
            {
                continue;
            }
            Destroy(waiting[i].gameObject);   // TODO 3c: give it back to the pool instead
            waiting[i] = null;
        }
    }
}
