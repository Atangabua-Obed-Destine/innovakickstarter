using UnityEngine;

/// <summary>Brings a customer every 0.05 s and removes each one after 2 s.
/// That is Market Rush on a very busy day, sped up so the problem is easy to see in the Profiler.</summary>
public class SlowSpawner : MonoBehaviour
{
    [SerializeField] private LabCustomer customerPrefab;
    [SerializeField] private float spawnEvery = 0.05f;
    [SerializeField] private float lifeSeconds = 2f;

    private float timer;

    private void Update()
    {
        timer += Time.deltaTime;
        while (timer >= spawnEvery)
        {
            timer -= spawnEvery;
            Vector3 where = new Vector3(Random.Range(-8f, 8f), Random.Range(-4f, 4f), 0f);
            LabCustomer c = Instantiate(customerPrefab, where, Quaternion.identity);
            c.patience = Random.Range(1f, 12f);
            Destroy(c.gameObject, lifeSeconds);
        }
    }
}
