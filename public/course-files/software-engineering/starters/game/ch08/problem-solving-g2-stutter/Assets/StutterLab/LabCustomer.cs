using UnityEngine;

/// <summary>A test customer for the Stutter Lab: a circle that waits and bobs a little.</summary>
public class LabCustomer : MonoBehaviour
{
    public float patience;      // seconds left before this customer gives up
    public float lifeLeft;      // seconds before the lab removes this customer

    public bool IsWaiting => patience > 0f;

    private void Update()
    {
        patience -= Time.deltaTime;
        // A gentle bob so you can see the customers are alive.
        transform.position += new Vector3(0f, Mathf.Sin(Time.time * 3f) * 0.002f, 0f);
    }
}
