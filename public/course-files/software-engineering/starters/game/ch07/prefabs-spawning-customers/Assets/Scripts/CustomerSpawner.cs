using MarketRush.Logic;
using UnityEngine;

// Every few seconds, a new customer arrives at a free queue spot by the counter.
public class CustomerSpawner : MonoBehaviour
{
    [SerializeField] private Customer customerPrefab;   // the prefab asset from the Project window
    [SerializeField] private Transform[] queueSpots;    // three empty GameObjects in front of the counter
    [SerializeField] private ProductCrate[] crates;     // the three crates: what customers can want
    [SerializeField] private float patienceSeconds = 12f;

    private Customer[] waiting; // waiting[i] is the customer at queueSpots[i], or null if the spot is free
    private float timer;

    private void Awake()
    {
        waiting = new Customer[queueSpots.Length];
    }

    private void Update()
    {
        // TODO 3: add this frame's time to timer. When timer reaches the day-1 spawn interval
        //         from the DayRules library class (do not type the number yourself),
        //         set timer back to 0 and call SpawnAtFreeSpot().
    }

    private void SpawnAtFreeSpot()
    {
        // TODO 4: find the FIRST queue spot whose waiting[i] is null. At that spot:
        //   - choose a random crate. Hint: Random.Range(0, n) gives a whole number from 0 to n - 1.
        //   - create a copy of customerPrefab at the spot's position with Instantiate(...).
        //     Instantiate(customerPrefab, ...) gives you back the new Customer.
        //   - call Setup on the new customer, then remember it in waiting[i].
        // If every spot is taken, do nothing.
    }

    // Each customer calls this when they leave, served or not.
    public void CustomerLeft(Customer customer, bool served)
    {
        // TODO 5: free the customer's spot: set the matching waiting[i] back to null.
        //         Then log "A customer was served." or "A customer gave up and left."
    }
}
