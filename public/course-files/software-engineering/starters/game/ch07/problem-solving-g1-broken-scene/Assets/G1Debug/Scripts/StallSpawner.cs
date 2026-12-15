using MarketRush.Logic;
using UnityEngine;

// Ayuk's customer spawner for the test stall.
public class StallSpawner : MonoBehaviour
{
    [SerializeField] private StallCustomer customerPrefab;
    [SerializeField] private Transform[] queueSpots;
    [SerializeField] private StallCrate[] crates;
    [SerializeField] private float patienceSeconds = 12f;

    private StallCustomer[] waiting;
    private float timer;

    private void Awake()
    {
        waiting = new StallCustomer[queueSpots.Length];
    }

    private void Update()
    {
        timer += Time.deltaTime;
        if (timer < DayRules.SpawnInterval(1)) return;
        timer = 0f;

        for (int i = 0; i < queueSpots.Length; i++)
        {
            if (waiting[i] != null) continue;
            StallCrate wanted = crates[Random.Range(0, crates.Length)];
            StallCustomer customer = Instantiate(customerPrefab, queueSpots[i].position, Quaternion.identity);
            waiting[i] = customer;
            Debug.Log($"A customer arrived at spot {i + 1} and wants {wanted.displayName}");
            return;
        }
    }

    public void CustomerLeft(StallCustomer customer, bool served)
    {
        for (int i = 0; i < waiting.Length; i++)
        {
            if (waiting[i] == customer) waiting[i] = null;
        }
        Debug.Log(served ? "Served!" : "A customer gave up.");
    }
}
