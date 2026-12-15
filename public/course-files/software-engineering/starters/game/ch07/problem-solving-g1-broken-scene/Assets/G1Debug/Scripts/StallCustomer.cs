using MarketRush.Logic;
using UnityEngine;

// A customer in Ayuk's test stall.
public class StallCustomer : MonoBehaviour
{
    public SpriteRenderer bubble;
    public Transform patienceBar;
    public int wantedId;

    private Patience patience;
    private StallSpawner spawner;
    private bool hasLeft;

    public void Setup(StallCrate wanted, float patienceSeconds, StallSpawner from)
    {
        wantedId = wanted.productId;
        bubble.color = wanted.colour;
        patience = new Patience(patienceSeconds);
        spawner = from;
    }

    private void Update()
    {
        patience.Tick(Time.deltaTime);
        patienceBar.localScale = new Vector3(patience.Fraction, patienceBar.localScale.y, 1f);
        if (patience.IsExpired)
        {
            Leave(false);
        }
    }

    public void Leave(bool served)
    {
        if (hasLeft) return;
        hasLeft = true;
        spawner.CustomerLeft(this, served);
        Destroy(gameObject);
    }
}
