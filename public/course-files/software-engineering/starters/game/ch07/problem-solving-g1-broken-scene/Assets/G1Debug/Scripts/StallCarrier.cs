using UnityEngine;

// Ayuk's pick-up-and-serve script, on the shopkeeper.
public class StallCarrier : MonoBehaviour
{
    [SerializeField] private SpriteRenderer carriedIcon;
    [SerializeField] private StallHud hud;

    private StallCrate carried;

    private void Start()
    {
        carriedIcon.enabled = false;
    }

    private void OnTriggerEnter2D(Collider2D other)
    {
        if (other.CompareTag("Crate") && carried == null)
        {
            carried = other.GetComponent<StallCrate>();
            carriedIcon.color = carried.colour;
            carriedIcon.enabled = true;
        }
        else if (other.CompareTag("Customer") && carried != null)
        {
            StallCustomer customer = other.GetComponent<StallCustomer>();
            if (customer.wantedId == carried.productId)
            {
                hud.AddSale(carried.price);
                customer.Leave(true);
                carried = null;
                carriedIcon.enabled = false;
            }
        }
    }
}
