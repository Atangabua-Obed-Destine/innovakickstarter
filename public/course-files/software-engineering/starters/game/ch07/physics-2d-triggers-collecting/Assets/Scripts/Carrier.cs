using UnityEngine;

// Lets the shopkeeper carry ONE product.
// Walk onto a crate with empty hands to pick up one item. It shows above the shopkeeper's head.
public class Carrier : MonoBehaviour
{
    [SerializeField] private SpriteRenderer carriedIcon; // a small square, child of the shopkeeper

    private ProductCrate carried; // null means empty hands

    public bool IsCarrying => carried != null;

    private void Start()
    {
        // TODO 1: hide the carried icon at the start (hands are empty).
        //         Hint: a SpriteRenderer has an "enabled" switch, like the tick box in the Inspector.
    }

    // TODO 2: add the method Unity calls when this object's collider starts to overlap
    //         a 2D trigger collider. Its exact name and parameter matter: a typo and Unity never calls it.
    //         Inside it: if the other object has the tag "Crate", get its ProductCrate component
    //         and call TryPickUp with it. Use CompareTag(...) to check the tag.

    private void TryPickUp(ProductCrate crate)
    {
        // TODO 3: do nothing if crate is null or the hands are already full.
        //         Otherwise remember the crate in carried, colour the icon with the crate's colour,
        //         show the icon, and log "Picked up <product name>".
    }
}
