using UnityEngine;

// Put this on the Player. Parcels are small boxes with "Is Trigger" ticked and the tag "Parcel".
public class ParcelCollector : MonoBehaviour
{
    [SerializeField] AudioSource pickupSound;   // optional
    public int Collected { get; private set; }

    // Like a click listener, but it fires when our capsule starts to overlap a trigger collider.
    void OnTriggerEnter(Collider other)
    {
        // TODO 1: only react to objects tagged "Parcel". Use other.CompareTag("Parcel"), not other.tag == "Parcel".

        // TODO 2: count it, hide the parcel (its gameObject.SetActive(false)),
        //         play pickupSound if there is one, and Debug.Log how many you have.
    }
}
