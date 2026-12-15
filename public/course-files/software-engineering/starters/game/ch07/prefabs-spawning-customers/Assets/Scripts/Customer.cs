using MarketRush.Logic;
using TMPro;
using UnityEngine;

// One customer standing at a queue spot by the counter.
// They want one product and wait a limited time (Patience), then leave.
public class Customer : MonoBehaviour
{
    [SerializeField] private SpriteRenderer bubble;   // shows the colour of the wanted product
    [SerializeField] private TextMeshPro wantLabel;   // optional: the product's name above the bubble
    [SerializeField] private Transform patienceBar;   // its width shrinks as patience runs out

    private Patience patience;       // plain C# library class from Assets/Scripts/Logic: no Unity code inside
    private CustomerSpawner spawner; // who to tell when this customer leaves
    private bool hasLeft;

    public int WantedProductId { get; private set; }

    // The spawner calls this right after it creates the customer.
    public void Setup(ProductCrate wanted, float patienceSeconds, CustomerSpawner from)
    {
        // TODO 1: remember which product they want (WantedProductId),
        //         colour the bubble with the product's colour,
        //         show the product's name in wantLabel ONLY if wantLabel is not null (it is optional),
        //         create their Patience with patienceSeconds,
        //         and remember the spawner in spawner.
    }

    private void Update()
    {
        if (patience == null || hasLeft)
        {
            return;
        }
        // TODO 2: make patience run down by the time this frame took (read Patience.cs to see how).
        //         Then set the patience bar's X scale to the fraction of patience left
        //         (copy localScale into a Vector3, change x, assign it back).
        //         If patience has run out, call Leave(false).
    }

    // Returns true if this was the product they wanted (then they leave happy).
    // You will use it in the Market Rush 0.1 project.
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
        Destroy(gameObject);
    }
}
