using MarketRush.Logic;
using TMPro;
using UnityEngine;

// One customer standing at a queue spot by the counter (Chapter 7), now POOLED:
// the same object comes back many times, so Setup() must reset EVERYTHING a previous visit changed.
public class Customer : MonoBehaviour
{
    [SerializeField] private SpriteRenderer bubble;   // shows the colour of the wanted product
    [SerializeField] private TextMeshPro wantLabel;   // optional: the product's name above the bubble
    [SerializeField] private Transform patienceBar;   // its width shrinks as patience runs out

    private Patience patience;
    private CustomerSpawner spawner;
    private bool hasLeft;

    public int WantedProductId { get; private set; }

    // The spawner calls this every time the customer comes out of the pool.
    public void Setup(ProductCrate wanted, float patienceSeconds, CustomerSpawner from)
    {
        WantedProductId = wanted.ProductId;
        bubble.color = wanted.Colour;
        if (wantLabel != null)
        {
            wantLabel.text = wanted.DisplayName;
        }
        patience = new Patience(patienceSeconds);
        spawner = from;
        // TODO 4: this object may have been used before. What else did the last visit change?
        //         Reset it here, or a recycled customer arrives already gone, or with an empty bar.
    }

    private void Update()
    {
        if (patience == null || hasLeft)
        {
            return;
        }
        patience.Tick(Time.deltaTime);

        Vector3 scale = patienceBar.localScale;     // Vector3 is a struct: no garbage
        scale.x = patience.Fraction;
        patienceBar.localScale = scale;

        if (patience.IsExpired)
        {
            Leave(false);
        }
    }

    // Returns true if this was the product they wanted (then they leave happy).
    public bool TryServe(int productId)
    {
        if (hasLeft || productId != WantedProductId)
        {
            return false;
        }
        Leave(true);
        return true;
    }

    private void Leave(bool served)
    {
        hasLeft = true;
        spawner.CustomerLeft(this, served);
        Destroy(gameObject);   // TODO 3b: delete this line when the spawner gives customers back to the pool
    }
}
